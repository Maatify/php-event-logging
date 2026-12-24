<?php

declare(strict_types=1);

/**
 * Proves which interpreter a verification lane really runs on.
 * Usage: php tests/Infrastructure/check-php.php 8.4
 */
$expected = $argv[1] ?? '';
$actual = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;

echo 'PHP ' . PHP_VERSION . ' (' . PHP_BINARY . ")\n";

if ($expected !== $actual) {
    fwrite(STDERR, "Expected PHP {$expected}, got {$actual}.\n");
    exit(1);
}
if (PHP_EXTRA_VERSION !== '') {
    fwrite(STDERR, 'PHP ' . PHP_VERSION . " is not a Stable release.\n");
    exit(1);
}
