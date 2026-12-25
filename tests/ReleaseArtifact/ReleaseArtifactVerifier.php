<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\ReleaseArtifact;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

/**
 * Performs the mechanical part of Release Artifact Verification for one commit and one exact version.
 *
 * It builds the two archives that Composer channels can serve, `git archive` and `composer archive`, and checks the
 * files inside them. It cannot judge the meaning of a text, so its success alone does not qualify a release.
 */
final class ReleaseArtifactVerifier
{
    private const string PACKAGE = 'maatify/php-event-logging';

    /** Files that stay in Git and must not reach a consumer. Everything else must be in both archives. */
    private const string REPOSITORY_ONLY = '~^(?:\.agents/|\.claude/|\.github/|docs/php-engineering-standards/|(?:\.gitattributes|\.gitignore|\.php-cs-fixer\.dist\.php|AGENTS\.md)$)~D';

    private const string PROHIBITED = '~(?:^|/)(?:\.env[^/]*|\.git|\.idea|\.vscode|\.DS_Store|\.phpunit[^/]*|\.phpstan[^/]*|vendor|node_modules|composer\.lock|auth\.json|id_(?:rsa|dsa|ecdsa|ed25519)|[^/]+\.(?:pem|key|p12|pfx|patch|tmp|log))(?:/|$)~iD';

    private const array REQUIRED_FILES = [
        'CHANGELOG.md',
        'CODE_OF_CONDUCT.md',
        'CONTRIBUTING.md',
        'EVENT_LOGGING_PACKAGE_REFERENCE.md',
        'LICENSE',
        'README.md',
        'SECURITY.md',
        'composer.json',
        'docs/guides/USAGE_GUIDE.md',
        'llms.txt',
    ];

    private const array REQUIRED_DIRECTORIES = ['examples/', 'schema/', 'src/'];

    /** @var list<array{string, string}> */
    private array $failures = [];

    /** @var array<string, string> */
    private array $hashes = [];

    public function __construct(private readonly string $repository) {}

    /**
     * @return array{failures: list<array{string, string}>, hashes: array<string, string>} each failure with the
     *     identifier of its obligation, and the SHA-256 of both archives and of the required files
     *
     * @throws RuntimeException when a needed command fails, so that an incomplete check never looks like a pass
     */
    public function verify(string $target, string $sha): array
    {
        $this->failures = [];
        $this->hashes = [];
        $work = sys_get_temp_dir() . '/release-artifact-' . bin2hex(random_bytes(8));
        if (!mkdir($work, 0700)) {
            throw new RuntimeException('Cannot create a temporary directory.');
        }

        try {
            if ($this->isCandidate($target, $sha, $work)) {
                $this->verifyCandidate($target, $sha, $work);
            }
        } finally {
            $this->run(['rm', '-rf', '--', $work], $this->repository, $work);
        }

        return ['failures' => $this->failures, 'hashes' => $this->hashes];
    }

    /** Returns what is wrong with the section of the version, or null. */
    public static function changelogProblem(string $changelog, string $target): ?string
    {
        preg_match_all('/^## \[([^\]\n]+)\](.*)$/m', self::withoutCodeBlocks($changelog), $headings, PREG_SET_ORDER);
        $versions = array_column($headings, 1);
        $positions = array_keys($versions, $target, true);
        if (count($positions) !== 1) {
            return sprintf('CHANGELOG.md has %d sections for %s instead of one.', count($positions), $target);
        }
        if (trim($headings[$positions[0]][2]) !== '') {
            return "The section {$target} of CHANGELOG.md has a date or other text before the publication.";
        }
        if ($positions[0] !== (strcasecmp($versions[0], 'Unreleased') === 0 ? 1 : 0)) {
            return "The section {$target} of CHANGELOG.md is not the newest version.";
        }

        return null;
    }

    private function isCandidate(string $target, string $sha, string $work): bool
    {
        $number = '(?:0|[1-9]\d*)';
        $identifier = "(?:{$number}|\\d*[a-zA-Z-][0-9a-zA-Z-]*)";
        if (preg_match("/^{$number}\\.{$number}\\.{$number}(?:-{$identifier}(?:\\.{$identifier})*)?$/D", $target) !== 1) {
            $this->fail('TARGET', "'{$target}' is not an exact SemVer version such as 1.0.0-rc.1.");
        }
        if (preg_match('/^[0-9a-f]{40}$/D', $sha) !== 1) {
            $this->fail('TARGET', "'{$sha}' is not a full commit SHA.");
        } elseif (trim($this->run(['git', 'rev-parse', '--verify', 'HEAD^{commit}'], $this->repository, $work)) !== $sha) {
            $this->fail('TARGET', "The checkout is not at {$sha}.");
        }
        if ($this->run(['git', 'status', '--porcelain', '--untracked-files=all'], $this->repository, $work) !== '') {
            $this->fail('TARGET', 'The checkout has uncommitted changes, so the verifier itself may differ from the commit.');
        }

        return $this->failures === [];
    }

    private function verifyCandidate(string $target, string $sha, string $work): void
    {
        // A fresh clone has only committed files and no local Git attributes.
        $clone = $work . '/clone';
        $this->run(['git', 'clone', '--quiet', '--no-checkout', '--', $this->repository, $clone], $work, $work);
        $this->run(['git', 'checkout', '--quiet', '--detach', $sha], $clone, $work);

        $tree = $this->tree($clone, $sha, $work);
        $this->verifyTree($tree);

        $this->run(['git', 'archive', '--format=tar', '--output=' . $work . '/git.tar', $sha], $clone, $work);
        $this->run(['composer', 'archive', '--quiet', '--no-interaction', '--no-plugins', '--format=tar', '--dir=' . $work, '--file=composer'], $clone, $work);

        foreach (['git', 'composer'] as $name) {
            $this->verifyArchive($name, $tree, $work);
        }

        $this->verifyManifest($clone, $target, $work);
        $this->verifyPresentation($clone, $target);
    }

    /** @return array<string, string> the blob ID of every shipped path */
    private function tree(string $clone, string $sha, string $work): array
    {
        $tree = [];
        foreach (explode("\0", rtrim($this->run(['git', 'ls-tree', '-r', '-z', $sha], $clone, $work), "\0")) as $entry) {
            if (preg_match('/^(\d+) \w+ ([0-9a-f]+)\t(.+)$/Ds', $entry, $match) !== 1) {
                throw new RuntimeException('Cannot read the tree of the commit.');
            }
            [, $mode, $blob, $path] = $match;
            if (preg_match(self::REPOSITORY_ONLY, $path) === 1) {
                continue;
            }
            if (!in_array($mode, ['100644', '100755'], true)) {
                $this->fail('RP-DIST', "{$path} is not a regular file.");
            }
            $tree[$path] = $blob;
        }

        return $tree;
    }

    /** @param array<string, string> $tree */
    private function verifyTree(array $tree): void
    {
        foreach (self::REQUIRED_FILES as $file) {
            if (!isset($tree[$file])) {
                $this->fail('RP-FILES', "The commit has no {$file}.");
            }
        }
        foreach (self::REQUIRED_DIRECTORIES as $directory) {
            if (!array_any(array_keys($tree), static fn(string $path): bool => str_starts_with($path, $directory))) {
                $this->fail('RP-FILES', "The commit has no files in {$directory}.");
            }
        }
    }

    /** @param array<string, string> $tree */
    private function verifyArchive(string $name, array $tree, string $work): void
    {
        $archive = "{$work}/{$name}.tar";
        $root = "{$work}/{$name}";
        mkdir($root);
        $this->run(['tar', '-xf', $archive, '-C', $root], $work, $work);
        $this->hashes["{$name} archive"] = (string) hash_file('sha256', $archive);

        $files = $this->files($root);
        foreach (array_diff(array_keys($tree), $files) as $path) {
            $this->fail('RP-FILES', "The {$name} archive lacks {$path}.");
        }
        foreach (array_diff($files, array_keys($tree)) as $path) {
            $this->fail('RP-FILES', "The {$name} archive must not contain {$path}.");
        }
        foreach ($files as $path) {
            if (preg_match(self::PROHIBITED, $path) === 1) {
                $this->fail('RP-FILES', "The {$name} archive contains the prohibited file {$path}.");
            }
            if (is_link("{$root}/{$path}")) {
                continue;
            }
            $content = $this->read("{$root}/{$path}");
            if (preg_match('/-----BEGIN [A-Z ]*PRIVATE KEY-----/', $content) === 1) {
                $this->fail('RP-FILES', "The {$name} archive contains a private key in {$path}.");
            }
            if (isset($tree[$path]) && sha1('blob ' . strlen($content) . "\0" . $content) !== $tree[$path]) {
                $this->fail('RP-DIST', "{$path} in the {$name} archive differs from the commit.");
            }
            if (in_array($path, self::REQUIRED_FILES, true)) {
                $this->hashes["{$name} {$path}"] = hash('sha256', $content);
            }
            if (str_ends_with($path, '.md') || $path === 'llms.txt') {
                foreach ($this->brokenLinks($files, $path, $content) as $link) {
                    $this->fail('RP-DIST', "{$path} in the {$name} archive has the broken link {$link}.");
                }
            }
        }
    }

    private function verifyManifest(string $clone, string $target, string $work): void
    {
        $manifest = json_decode($this->read($clone . '/composer.json'), true);
        if (!is_array($manifest) || ($manifest['name'] ?? null) !== self::PACKAGE) {
            $this->fail('RP-MANIFEST', 'composer.json does not name ' . self::PACKAGE . '.');
        } elseif (($manifest['version'] ?? $target) !== $target) {
            $this->fail('RP-MANIFEST', "composer.json declares another version than {$target}.");
        }

        try {
            $this->run(['composer', 'validate', '--strict', '--no-interaction', '--no-plugins'], $clone, $work);
        } catch (RuntimeException $exception) {
            $this->fail('RP-MANIFEST', $exception->getMessage());
        }
    }

    private function verifyPresentation(string $clone, string $target): void
    {
        // Another version can contain this one, as 1.0.0-rc.1 contains 1.0.0.
        $version = preg_quote($target, '/') . '(?![0-9A-Za-z+-]|\.[0-9A-Za-z])';
        $checks = [
            ['RP-ID-TARGET', 'README.md', "/(?<![0-9A-Za-z.+-])v?{$version}/", "does not name {$target}"],
            ['RP-INSTALL', 'README.md', '/composer require ' . preg_quote(self::PACKAGE, '/') . ":{$version}/", "does not show how to install exactly {$target}"],
            ['RP-SEC-LIFECYCLE', 'SECURITY.md', "/(?<![0-9A-Za-z.+-])v?{$version}/", "does not name {$target}"],
        ];
        foreach ($checks as [$obligation, $file, $pattern, $problem]) {
            if (is_file("{$clone}/{$file}") && preg_match($pattern, $this->read("{$clone}/{$file}")) !== 1) {
                $this->fail($obligation, "{$file} {$problem}.");
            }
        }

        if (is_file($clone . '/CHANGELOG.md')) {
            $problem = self::changelogProblem($this->read($clone . '/CHANGELOG.md'), $target);
            if ($problem !== null) {
                $this->fail('RP-CL-STRUCT', $problem);
            }
        }
    }

    /**
     * @param list<string> $files
     * @return list<string>
     */
    private function brokenLinks(array $files, string $source, string $content): array
    {
        $text = self::withoutCodeBlocks($content);
        preg_match_all('/\]\(<?([^)>\s]+)>?(?:\s+"[^"]*")?\)|(?:href|src)="([^"]+)"|^\[[^\]]+\]:\s*(\S+)/m', $text, $matches, PREG_SET_ORDER);

        $broken = [];
        foreach ($matches as $match) {
            $link = $match[count($match) - 1];
            if (preg_match('/^(?:[a-z][a-z0-9+.-]*:|#|\/\/)/i', $link) === 1) {
                continue;
            }
            $path = self::resolve(dirname($source), rawurldecode(explode('#', $link, 2)[0]));
            $exists = $path !== null && ($path === ''
                || in_array($path, $files, true)
                || array_any($files, static fn(string $file): bool => str_starts_with($file, $path . '/')));
            if (!$exists) {
                $broken[] = $link;
            }
        }

        return $broken;
    }

    /** Returns the path from the root of the archive, or null when the link leaves it. */
    private static function resolve(string $directory, string $link): ?string
    {
        $parts = [];
        foreach (explode('/', str_starts_with($link, '/') ? $link : "{$directory}/{$link}") as $part) {
            if ($part === '..') {
                if ($parts === []) {
                    return null;
                }
                array_pop($parts);
            } elseif ($part !== '' && $part !== '.') {
                $parts[] = $part;
            }
        }

        return implode('/', $parts);
    }

    private static function withoutCodeBlocks(string $markdown): string
    {
        return (string) preg_replace('/^ {0,3}(`{3,}|~{3,}).*?(?:^ {0,3}\1[`~]*\s*$|\z)/ms', '', $markdown);
    }

    /** @return list<string> */
    private function files(string $root): array
    {
        $files = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file instanceof SplFileInfo) {
                $files[] = substr($file->getPathname(), strlen($root) + 1);
            }
        }
        sort($files);

        return $files;
    }

    private function read(string $file): string
    {
        $content = file_get_contents($file);
        if ($content === false) {
            throw new RuntimeException("Cannot read {$file}.");
        }

        return $content;
    }

    private function fail(string $obligation, string $problem): void
    {
        $this->failures[] = [$obligation, $problem];
    }

    /** @param non-empty-list<string> $command */
    private function run(array $command, string $directory, string $work): string
    {
        // Settings of the user or of a surrounding Git command must not change the result.
        $environment = array_filter(getenv(), static fn(string $name): bool => !str_starts_with($name, 'GIT_') && !str_starts_with($name, 'COMPOSER'), ARRAY_FILTER_USE_KEY);
        $environment = [
            ...$environment,
            'COMPOSER_DISABLE_NETWORK' => '1',
            'COMPOSER_HOME' => $work . '/composer-home',
            'GIT_ATTR_NOSYSTEM' => '1',
            'GIT_CONFIG_GLOBAL' => '/dev/null',
            'GIT_CONFIG_NOSYSTEM' => '1',
            'GIT_NO_REPLACE_OBJECTS' => '1',
        ];

        $output = tmpfile();
        $errors = tmpfile();
        if ($output === false || $errors === false) {
            throw new RuntimeException('Cannot create a temporary file.');
        }
        $process = proc_open($command, [['file', '/dev/null', 'r'], $output, $errors], $pipes, $directory, $environment);
        $status = is_resource($process) ? proc_close($process) : -1;
        rewind($output);
        rewind($errors);
        if ($status !== 0) {
            throw new RuntimeException(sprintf('"%s" failed: %s', implode(' ', array_slice($command, 0, 2)), trim(stream_get_contents($errors) . stream_get_contents($output))));
        }

        return (string) stream_get_contents($output);
    }
}
