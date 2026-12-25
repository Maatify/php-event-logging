<?php

declare(strict_types=1);

/**
 * Checks the archives of the checked-out commit as the release of one exact version.
 *
 * Usage: composer verify:release -- <version> <full-commit-sha>
 */

use Maatify\EventLogging\Tests\ReleaseArtifact\ReleaseArtifactVerifier;

require __DIR__ . '/ReleaseArtifactVerifier.php';

$arguments = $_SERVER['argv'] ?? null;
if (!is_array($arguments) || count($arguments) !== 3 || !is_string($arguments[1]) || !is_string($arguments[2])) {
    fwrite(STDERR, "Usage: composer verify:release -- <version> <full-commit-sha>\n");
    exit(2);
}
[, $target, $sha] = $arguments;

try {
    $result = (new ReleaseArtifactVerifier(dirname(__DIR__, 2)))->verify($target, $sha);
} catch (RuntimeException $exception) {
    fwrite(STDERR, "Not verified: {$exception->getMessage()}\n");
    exit(1);
}

echo "Release artifact of maatify/php-event-logging {$target} at {$sha}\n\nSHA-256:\n";
foreach ($result['hashes'] as $name => $hash) {
    echo "  {$hash}  {$name}\n";
}

$failed = [];
foreach ($result['failures'] as [$obligation, $problem]) {
    $failed[$obligation][] = $problem;
}

echo "\nMechanical checks:\n";
foreach (['TARGET', 'RP-MANIFEST', 'RP-FILES', 'RP-DIST', 'RP-CL-STRUCT', 'RP-ID-TARGET', 'RP-INSTALL', 'RP-SEC-LIFECYCLE'] as $obligation) {
    $state = isset($failed[$obligation]) ? 'FAIL' : ($obligation !== 'TARGET' && isset($failed['TARGET']) ? 'NOT RUN' : 'PASS');
    echo "  {$state}  {$obligation}\n";
    foreach ($failed[$obligation] ?? [] as $problem) {
        echo "        {$problem}\n";
    }
}

echo "\nThe Lead must still judge the meaning of the release files for:\n";
echo "  RP-ID-TARGET, RP-INSTALL, RP-SEC-LIFECYCLE, RP-NO-FALSE-PUB, RP-TIME-SCOPE, RP-CL-SEMANTIC\n";
echo "\nMechanical result: " . ($failed === [] ? 'PASS. This alone does not qualify the release.' : 'FAIL') . "\n";

exit($failed === [] ? 0 : 1);
