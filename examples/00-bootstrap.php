<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Maatify\SharedCommon\Infrastructure\SystemClock;
use Psr\Log\AbstractLogger;

/**
 * 00 - Host dependencies shared by the other examples.
 *
 * The package never opens a connection itself: the host supplies PDO, a clock and an optional PSR-3 logger.
 *
 * To run the examples, create an empty MySQL database, apply the files in schema/ to it, then set
 * DB_DSN, DB_USER and DB_PASSWORD.
 */

function example_pdo(): PDO
{
    $dsn = getenv('DB_DSN');
    if (! is_string($dsn) || $dsn === '') {
        fwrite(STDERR, "Set DB_DSN, DB_USER and DB_PASSWORD to a MySQL database that has the package schema.\n");
        exit(1);
    }

    return new PDO($dsn, getenv('DB_USER') ?: null, getenv('DB_PASSWORD') ?: null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}

function example_clock(): SystemClock
{
    return new SystemClock(new DateTimeZone('UTC'));
}

/** Prints and counts what a fail-open domain reports when it cannot store an event. */
final class ExampleLogger extends AbstractLogger
{
    public int $reports = 0;

    /** @param array<mixed> $context */
    public function log($level, string|\Stringable $message, array $context = []): void
    {
        $this->reports++;
        echo sprintf("FALLBACK LOGGER [%s] %s %s\n", is_string($level) ? $level : 'unknown', $message, json_encode($context));
    }
}

function example_logger(): ExampleLogger
{
    return new ExampleLogger();
}

/**
 * Ends the example with an error when a fail-open domain reported a problem.
 *
 * A fail-open Recorder returns normally even when nothing was stored, so the fallback logger is the only place
 * where the host can see the failure.
 */
function example_require_no_reports(ExampleLogger $logger): void
{
    if ($logger->reports > 0) {
        fwrite(STDERR, "The event was not stored. The fallback logger shows the reason.\n");
        exit(1);
    }
}
