<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Regression;

use Maatify\EventLogging\Tests\ReleaseArtifact\ReleaseArtifactVerifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/** Runs the verifier on small repositories of its own, without the network and without the release files of this one. */
final class ReleaseArtifactVerifierTest extends TestCase
{
    private const string TARGET = '1.0.0-rc.1';

    private string $repository;

    protected function setUp(): void
    {
        $this->repository = sys_get_temp_dir() . '/release-fixture-' . bin2hex(random_bytes(8));
        mkdir($this->repository);
    }

    protected function tearDown(): void
    {
        $this->execute(['rm', '-rf', '--', $this->repository]);
    }

    public function testACompleteArtifactPassesAndItsHashesAreReported(): void
    {
        $files = self::artifact();
        $sha = $this->commit($files);
        // Local Git attributes and ignored files are not part of the commit.
        file_put_contents($this->repository . '/.git/info/attributes', "/LICENSE export-ignore\n");
        file_put_contents($this->repository . '/.git/info/exclude', "/local.txt\n");
        file_put_contents($this->repository . '/local.txt', 'local');

        $result = (new ReleaseArtifactVerifier($this->repository))->verify(self::TARGET, $sha);

        $this->assertSame([], $result['failures']);
        $this->assertCount(22, $result['hashes']);
        foreach (['git', 'composer'] as $archive) {
            $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $result['hashes']["{$archive} archive"]);
            $this->assertSame(hash('sha256', $files['README.md']), $result['hashes']["{$archive} README.md"]);
        }
    }

    public function testEveryPresentationProblemIsReported(): void
    {
        $sha = $this->commit([
            ...self::artifact(),
            'README.md' => "# Package 1.0.0-rc.10\n\n`composer require maatify/php-event-logging:1.0.0-rc.10`\n",
            'SECURITY.md' => "Artifact: 1.0.0\n",
            'CHANGELOG.md' => "## [Unreleased]\n\n## [1.0.0-rc.1] - 2026-01-01\n",
            'composer.json' => self::manifest(['version' => '1.0.0-rc.2']),
            'llms.txt' => "[Rules](AGENTS.md)\n[Outside](../other)\n[Source](src/)\n[Web](https://example.com/x)\n",
        ]);

        $this->assertProblems([
            'RP-CL-STRUCT: The section 1.0.0-rc.1 of CHANGELOG.md has a date or other text before the publication.',
            'RP-DIST: llms.txt in the composer archive has the broken link ../other.',
            'RP-DIST: llms.txt in the composer archive has the broken link AGENTS.md.',
            'RP-DIST: llms.txt in the git archive has the broken link ../other.',
            'RP-DIST: llms.txt in the git archive has the broken link AGENTS.md.',
            'RP-ID-TARGET: README.md does not name 1.0.0-rc.1.',
            'RP-INSTALL: README.md does not show how to install exactly 1.0.0-rc.1.',
            'RP-MANIFEST: composer.json declares another version than 1.0.0-rc.1.',
            'RP-SEC-LIFECYCLE: SECURITY.md does not name 1.0.0-rc.1.',
        ], $sha, ['"composer validate" failed']);
    }

    public function testEveryDifferenceBetweenTheCommitAndTheArchivesIsReported(): void
    {
        $sha = $this->commit([
            ...self::artifact(),
            '.gitattributes' => "/.gitattributes export-ignore\n/LICENSE export-ignore\n/docs/id.md export-subst\n",
            'composer.json' => self::manifest(['archive' => ['exclude' => ['/schema']]]),
            'docs/id.md' => "\$Format:%H\$\n",
            'config/.env.local' => "A=1\n",
            'docs/note.md' => '-----BEGIN ' . "PRIVATE KEY-----\n",
        ]);

        $this->assertProblems([
            'RP-DIST: docs/id.md in the git archive differs from the commit.',
            'RP-FILES: The composer archive contains a private key in docs/note.md.',
            'RP-FILES: The composer archive contains the prohibited file config/.env.local.',
            'RP-FILES: The composer archive lacks LICENSE.',
            'RP-FILES: The composer archive lacks schema/schema.sql.',
            'RP-FILES: The composer archive must not contain AGENTS.md.',
            'RP-FILES: The git archive contains a private key in docs/note.md.',
            'RP-FILES: The git archive contains the prohibited file config/.env.local.',
            'RP-FILES: The git archive lacks LICENSE.',
            'RP-FILES: The git archive must not contain AGENTS.md.',
        ], $sha);
    }

    public function testAMissingFileAndAnotherPackageAreReported(): void
    {
        $files = [...self::artifact(), 'composer.json' => self::manifest(['name' => 'maatify/event-logging'])];
        unset($files['SECURITY.md'], $files['CHANGELOG.md'], $files['examples/01.php']);

        $this->assertProblems([
            'RP-DIST: llms.txt in the composer archive has the broken link examples/.',
            'RP-DIST: llms.txt in the git archive has the broken link examples/.',
            'RP-FILES: The commit has no CHANGELOG.md.',
            'RP-FILES: The commit has no SECURITY.md.',
            'RP-FILES: The commit has no files in examples/.',
            'RP-MANIFEST: composer.json does not name maatify/php-event-logging.',
        ], $this->commit($files));
    }

    public function testAnotherCommitOrVersionIsNotVerified(): void
    {
        $sha = $this->commit(self::artifact());
        $verifier = new ReleaseArtifactVerifier($this->repository);

        foreach (['v1.0.0', '1.0', '1.0.0-rc.01', '1.0.0+build', "1.0.0\n", '^1.0.0', ''] as $target) {
            $this->assertSame(['TARGET'], array_column($verifier->verify($target, $sha)['failures'], 0), $target);
        }
        foreach ([substr($sha, 0, 12), 'HEAD', str_repeat('0', 40)] as $other) {
            $this->assertSame(['TARGET'], array_column($verifier->verify(self::TARGET, $other)['failures'], 0), $other);
        }

        file_put_contents($this->repository . '/new.php', '');
        $result = $verifier->verify(self::TARGET, $sha);
        $this->assertSame(['TARGET'], array_column($result['failures'], 0));
        $this->assertSame([], $result['hashes']);
    }

    public function testACommandThatFailsIsNotAPass(): void
    {
        $this->expectException(RuntimeException::class);
        (new ReleaseArtifactVerifier($this->repository))->verify(self::TARGET, str_repeat('0', 40));
    }

    #[DataProvider('changelogs')]
    public function testTheChangelogHasOneUndatedSectionForTheNewestVersion(string $changelog, bool $valid): void
    {
        $this->assertSame($valid, ReleaseArtifactVerifier::changelogProblem($changelog, self::TARGET) === null);
    }

    /** @return iterable<string, array{string, bool}> */
    public static function changelogs(): iterable
    {
        yield 'after unreleased' => ["## [Unreleased]\n\n## [1.0.0-rc.1]\n\n## [0.9.0] - 2026-01-01\n", true];
        yield 'without unreleased' => ["## [1.0.0-rc.1]\n\n## [0.9.0] - 2026-01-01\n", true];
        yield 'an example is not a section' => ["## [1.0.0-rc.1]\n\n```md\n## [1.0.0-rc.1] - 2026-01-01\n```\n", true];
        yield 'missing' => ["## [Unreleased]\n", false];
        yield 'only in an example' => ["```md\n## [1.0.0-rc.1]\n```\n", false];
        yield 'twice' => ["## [1.0.0-rc.1]\n\n## [1.0.0-rc.1]\n", false];
        yield 'dated' => ["## [1.0.0-rc.1] - 2026-01-01\n", false];
        yield 'not the newest' => ["## [1.0.0-rc.2]\n\n## [1.0.0-rc.1]\n", false];
        yield 'before unreleased' => ["## [1.0.0-rc.1]\n\n## [Unreleased]\n", true];
    }

    /**
     * @param list<string> $expected
     * @param list<string> $prefixes problems that must occur too, but whose exact text belongs to another tool
     */
    private function assertProblems(array $expected, string $sha, array $prefixes = []): void
    {
        $problems = [];
        $found = [];
        foreach ((new ReleaseArtifactVerifier($this->repository))->verify(self::TARGET, $sha)['failures'] as [$obligation, $problem]) {
            $prefix = array_find($prefixes, static fn(string $prefix): bool => str_starts_with($problem, $prefix));
            if ($prefix === null) {
                $problems[] = "{$obligation}: {$problem}";
            } else {
                $found[] = $prefix;
            }
        }
        sort($problems);
        $this->assertSame($expected, $problems);
        $this->assertSame($prefixes, $found);
    }

    /** @return array<string, string> */
    private static function artifact(): array
    {
        return [
            '.gitattributes' => "/.gitattributes export-ignore\n/AGENTS.md export-ignore\n",
            'AGENTS.md' => "Rules\n",
            'CHANGELOG.md' => "## [Unreleased]\n\n## [1.0.0-rc.1]\n\n- First version\n",
            'CODE_OF_CONDUCT.md' => "Conduct\n",
            'CONTRIBUTING.md' => "Contributing\n",
            'EVENT_LOGGING_PACKAGE_REFERENCE.md' => "Reference\n",
            'LICENSE' => "License\n",
            'README.md' => "# Package 1.0.0-rc.1\n\n`composer require maatify/php-event-logging:1.0.0-rc.1` works after publication.\n\n[Guide](docs/guides/USAGE_GUIDE.md#start)\n",
            'SECURITY.md' => "Artifact: 1.0.0-rc.1\n",
            'composer.json' => self::manifest([]),
            'docs/guides/USAGE_GUIDE.md' => "[Readme](../../README.md)\n",
            'examples/01.php' => "<?php\n",
            'llms.txt' => "[Examples](examples/)\n",
            'schema/schema.sql' => "SELECT 1;\n",
            'src/A.php' => "<?php\n",
        ];
    }

    /** @param array<string, mixed> $changes */
    private static function manifest(array $changes): string
    {
        return json_encode([
            'name' => 'maatify/php-event-logging',
            'description' => 'Fixture',
            'type' => 'library',
            'license' => 'proprietary',
            'require' => ['php' => '^8.4'],
            ...$changes,
        ], JSON_THROW_ON_ERROR);
    }

    /** @param array<string, string> $files */
    private function commit(array $files): string
    {
        foreach ($files as $path => $content) {
            $directory = dirname($this->repository . '/' . $path);
            if (!is_dir($directory)) {
                mkdir($directory, recursive: true);
            }
            file_put_contents($this->repository . '/' . $path, $content);
        }
        $this->execute(['git', 'init', '--quiet']);
        $this->execute(['git', 'add', '--all', '--force']);
        $this->execute(['git', '-c', 'user.name=Test', '-c', 'user.email=test@example.com', '-c', 'commit.gpgsign=false', 'commit', '--quiet', '--no-verify', '--message=Fixture']);

        return trim($this->execute(['git', 'rev-parse', 'HEAD']));
    }

    /** @param non-empty-list<string> $command */
    private function execute(array $command): string
    {
        $process = proc_open($command, [1 => ['pipe', 'w']], $pipes, $this->repository);
        $this->assertIsResource($process);
        $output = (string) stream_get_contents($pipes[1]);
        $this->assertSame(0, proc_close($process), implode(' ', $command));

        return $output;
    }
}
