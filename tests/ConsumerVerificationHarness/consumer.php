<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

const HARNESS_TABLES = [
    'maa_event_logging_audit_trail',
    'maa_event_logging_audit_trail_archive',
    'maa_event_logging_authoritative_audit_log',
    'maa_event_logging_authoritative_audit_outbox',
    'maa_event_logging_authoritative_audit_pending',
    'maa_event_logging_behavior_trace',
    'maa_event_logging_behavior_trace_archive',
    'maa_event_logging_delivery_operations',
    'maa_event_logging_diagnostics_telemetry',
    'maa_event_logging_security_signals',
];

function harnessEnvironment(string $name): string
{
    $value = getenv($name);
    if (! is_string($value) || $value === '') {
        throw new RuntimeException("Missing required consumer harness environment variable: {$name}");
    }

    return $value;
}

function harnessPdo(): PDO
{
    return new PDO(
        harnessEnvironment('EVENT_LOGGING_TEST_MYSQL_DSN'),
        harnessEnvironment('EVENT_LOGGING_TEST_MYSQL_USER'),
        harnessEnvironment('EVENT_LOGGING_TEST_MYSQL_PASSWORD'),
        [
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ],
    );
}

/** Applies the schema files that Composer installed with the package. */
function harnessInstallSchema(PDO $pdo): void
{
    $files = glob(__DIR__ . '/vendor/maatify/php-event-logging/schema/schema.*.sql');
    harnessExpect(8, is_array($files) ? count($files) : 0, 'installed schema files');

    foreach ($files ?: [] as $file) {
        $pdo->exec((string) file_get_contents($file));
    }
}

function harnessDropSchema(PDO $pdo): void
{
    $pdo->exec('DROP TABLE IF EXISTS ' . implode(', ', HARNESS_TABLES));
}

/** @return array<string, int> */
function harnessRowCounts(PDO $pdo): array
{
    $counts = [];
    foreach (HARNESS_TABLES as $table) {
        $statement = $pdo->query("SELECT COUNT(*) FROM {$table}");
        $counts[$table] = $statement === false ? -1 : (int) $statement->fetchColumn();
    }

    return $counts;
}

function harnessExpect(mixed $expected, mixed $actual, string $what): void
{
    if ($actual !== $expected) {
        throw new RuntimeException(sprintf(
            'Unexpected %s. Expected %s, got %s.',
            $what,
            var_export($expected, true),
            var_export($actual, true),
        ));
    }
}
