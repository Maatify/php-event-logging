<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Integration\Support;

use PDO;
use Pdo\Mysql;
use RuntimeException;

/** Connects to the disposable server started by tests/Infrastructure/with-mysql.sh. */
final class MysqlTestDatabase
{
    private const array TABLES = [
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

    /** @param array<int, mixed> $options */
    public static function connect(array $options = []): PDO
    {
        return new PDO(
            self::environment('EVENT_LOGGING_TEST_MYSQL_DSN'),
            self::environment('EVENT_LOGGING_TEST_MYSQL_USER'),
            self::environment('EVENT_LOGGING_TEST_MYSQL_PASSWORD'),
            $options + [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                // A failed test can leave a transaction open. Dropping the tables must then fail and not wait for a year.
                Mysql::ATTR_INIT_COMMAND => 'SET SESSION lock_wait_timeout = 5',
            ],
        );
    }

    /** Drops every package table. An open transaction is rolled back first. */
    public static function dropTables(PDO $pdo): void
    {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $pdo->exec('DROP TABLE IF EXISTS ' . implode(', ', self::TABLES));
    }

    private static function environment(string $name): string
    {
        $value = getenv($name);
        if (! is_string($value) || $value === '') {
            throw new RuntimeException("$name is missing. Run the suite with \"composer test:integration\".");
        }

        return $value;
    }
}
