<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Integration\Recording;

use Closure;
use DateTimeImmutable;
use Maatify\EventLogging\AuditTrail\DTO\AuditTrailQueryDTO;
use Maatify\EventLogging\AuditTrail\Infrastructure\Mysql\AuditTrailLoggerMysqlRepository;
use Maatify\EventLogging\AuditTrail\Infrastructure\Mysql\AuditTrailQueryMysqlRepository;
use Maatify\EventLogging\AuditTrail\Recorder\AuditTrailRecorder;
use Maatify\EventLogging\AuthoritativeAudit\Exception\AuthoritativeAuditStorageException;
use Maatify\EventLogging\AuthoritativeAudit\Infrastructure\Mysql\AuthoritativeAuditOutboxWriterMysqlRepository;
use Maatify\EventLogging\AuthoritativeAudit\Recorder\AuthoritativeAuditRecorder;
use Maatify\EventLogging\BehaviorTrace\DTO\BehaviorTraceCursorDTO;
use Maatify\EventLogging\BehaviorTrace\DTO\BehaviorTraceQueryDTO;
use Maatify\EventLogging\BehaviorTrace\Infrastructure\Mysql\BehaviorTraceQueryMysqlRepository;
use Maatify\EventLogging\BehaviorTrace\Infrastructure\Mysql\BehaviorTraceWriterMysqlRepository;
use Maatify\EventLogging\BehaviorTrace\Recorder\BehaviorTraceRecorder;
use Maatify\EventLogging\DeliveryOperations\DTO\DeliveryOperationsAdminQueryRequestDTO;
use Maatify\EventLogging\DeliveryOperations\DTO\DeliveryOperationsQueryDTO;
use Maatify\EventLogging\DeliveryOperations\Infrastructure\Mysql\DeliveryOperationsAdminQueryMysqlRepository;
use Maatify\EventLogging\DeliveryOperations\Infrastructure\Mysql\DeliveryOperationsLoggerMysqlRepository;
use Maatify\EventLogging\DeliveryOperations\Infrastructure\Mysql\DeliveryOperationsQueryMysqlRepository;
use Maatify\EventLogging\DeliveryOperations\Recorder\DeliveryOperationsRecorder;
use Maatify\EventLogging\DiagnosticsTelemetry\DTO\DiagnosticsTelemetryCursorDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\DTO\DiagnosticsTelemetryQueryDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\Infrastructure\Mysql\DiagnosticsTelemetryLoggerMysqlRepository;
use Maatify\EventLogging\DiagnosticsTelemetry\Infrastructure\Mysql\DiagnosticsTelemetryQueryMysqlRepository;
use Maatify\EventLogging\DiagnosticsTelemetry\Recorder\DiagnosticsTelemetryRecorder;
use Maatify\EventLogging\SecuritySignals\DTO\SecuritySignalsQueryDTO;
use Maatify\EventLogging\SecuritySignals\Infrastructure\Mysql\SecuritySignalsLoggerMysqlRepository;
use Maatify\EventLogging\SecuritySignals\Infrastructure\Mysql\SecuritySignalsQueryMysqlRepository;
use Maatify\EventLogging\SecuritySignals\Recorder\SecuritySignalsRecorder;
use Maatify\EventLogging\Tests\Integration\Support\MysqlIntegrationTestCase;
use Maatify\EventLogging\Tests\Support\FixedClock;
use Maatify\EventLogging\Tests\Support\SpyLogger;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * Records through every Recorder with a host clock that is not UTC, then reads the row back from MySQL.
 */
#[CoversNothing]
final class RecorderToMysqlTest extends MysqlIntegrationTestCase
{
    private const string LOCAL_TIME = '2024-06-01T02:30:00.123456+03:00';
    private const string STORED_TIME = '2024-05-31 23:30:00.123456';

    protected function getDomainSchemaFile(): string
    {
        return $this->getDomainSchemaFiles()[0];
    }

    /** @return list<string> */
    protected function getDomainSchemaFiles(): array
    {
        return [
            'src/AuditTrail/Database/schema.maa_event_logging_audit_trail.sql',
            'src/AuthoritativeAudit/Database/schema.maa_event_logging_authoritative_audit.sql',
            'src/BehaviorTrace/Database/schema.maa_event_logging_behavior_trace.sql',
            'src/DeliveryOperations/Database/schema.maa_event_logging_delivery_operations.sql',
            'src/DiagnosticsTelemetry/Database/schema.maa_event_logging_diagnostics_telemetry.sql',
            'src/SecuritySignals/Database/schema.maa_event_logging_security_signals.sql',
        ];
    }

    /** @return array<int, string> */
    protected function getTableNames(): array
    {
        return [
            'maa_event_logging_audit_trail',
            'maa_event_logging_authoritative_audit_outbox',
            'maa_event_logging_authoritative_audit_log',
            'maa_event_logging_behavior_trace',
            'maa_event_logging_delivery_operations',
            'maa_event_logging_diagnostics_telemetry',
            'maa_event_logging_security_signals',
        ];
    }

    public function testEveryRecorderStoresUtcAndTheSameInstantFindsTheRow(): void
    {
        $this->recordAll($this->connection(), null);
        $pdo = $this->connection();

        foreach ($this->getTableNames() as $table) {
            if ($table === 'maa_event_logging_authoritative_audit_log') {
                continue;
            }
            $column = str_ends_with($table, '_outbox') ? 'created_at' : 'occurred_at';
            $statement = $pdo->query("SELECT $column FROM $table");
            $this->assertNotFalse($statement);
            $this->assertSame([self::STORED_TIME], $statement->fetchAll(PDO::FETCH_COLUMN), $table);
        }

        $at = new DateTimeImmutable(self::LOCAL_TIME);
        foreach ($this->finders($pdo) as $domain => $find) {
            $this->assertSame(1, $find($at, null, null), "$domain date range");
            $this->assertSame(1, $find(null, $at, PHP_INT_MAX), "$domain cursor on the same instant");
            $this->assertSame(0, $find(null, $at, 1), "$domain cursor after the row");
        }

        $this->assertCount(0, iterator_to_array((new BehaviorTraceQueryMysqlRepository($pdo))->read(new BehaviorTraceCursorDTO($at, 1))));
        $this->assertCount(1, iterator_to_array((new BehaviorTraceQueryMysqlRepository($pdo))->read(new BehaviorTraceCursorDTO($at, 0), -5)));
        $this->assertCount(0, iterator_to_array((new DiagnosticsTelemetryQueryMysqlRepository($pdo))->read(new DiagnosticsTelemetryCursorDTO($at, 1))));
        $this->assertCount(1, iterator_to_array((new DiagnosticsTelemetryQueryMysqlRepository($pdo))->read(new DiagnosticsTelemetryCursorDTO($at, 0), -5)));
    }

    public function testOversizedMultibyteTextIsStoredInsteadOfLosingTheEvent(): void
    {
        $logger = new SpyLogger();
        $this->recordAll($this->connection(), $logger, str_repeat('ع', 2000));

        $this->assertSame([], $logger->logs);
        foreach ($this->finders($this->connection()) as $domain => $find) {
            $this->assertSame(1, $find(null, null, null), $domain);
        }
    }

    public function testStorageFailureIsReportedWhenPdoOnlyReturnsFalse(): void
    {
        $pdo = $this->connection();
        foreach ($this->getTableNames() as $table) {
            $pdo->exec("DROP TABLE $table");
        }

        try {
            $silent = $this->connection();
            $silent->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_SILENT);
            $logger = new SpyLogger();

            try {
                $this->recordAuthoritative($silent);
                $this->fail('AuthoritativeAudit must fail closed.');
            } catch (AuthoritativeAuditStorageException $exception) {
                $this->assertInstanceOf(PDOException::class, $exception->getPrevious());
            }

            $this->recordFailOpen($silent, $logger);
            $this->assertSame(array_fill(0, 5, 'error'), array_column($logger->logs, 'level'));
        } finally {
            $this->setUpSchema();
        }
    }

    public function testDeliveryMetadataFilterAcceptsKeysThatStartWithADigit(): void
    {
        $pdo = $this->connection();
        (new DeliveryOperationsRecorder(new DeliveryOperationsLoggerMysqlRepository($pdo), new FixedClock()))
            ->record('email', 'send', 'sent', metadata: ['2fa' => ['1st' => 'sms']]);
        $repository = new DeliveryOperationsAdminQueryMysqlRepository($pdo);

        $this->assertSame(1, $repository->paginate(new DeliveryOperationsAdminQueryRequestDTO(metadataFilters: ['$.2fa.1st' => 'sms']))->filtered);
        $this->assertSame(0, $repository->paginate(new DeliveryOperationsAdminQueryRequestDTO(metadataFilters: ['$.2fa.1st' => 'app']))->filtered);
    }

    private function recordAll(PDO $pdo, ?SpyLogger $logger, string $text = 'text'): void
    {
        $this->recordAuthoritative($pdo);
        $this->recordFailOpen($pdo, $logger, $text);
    }

    private function recordAuthoritative(PDO $pdo): void
    {
        (new AuthoritativeAuditRecorder(new AuthoritativeAuditOutboxWriterMysqlRepository($pdo), $this->clock()))
            ->record('update', 'doc', 1, 'HIGH', 'ADMIN', 1, ['field' => 'x'], 'corr');
    }

    private function recordFailOpen(PDO $pdo, ?SpyLogger $logger, string $text = 'text'): void
    {
        $clock = $this->clock();
        (new AuditTrailRecorder(new AuditTrailLoggerMysqlRepository($pdo), $clock, $logger))
            ->record($text, 'USER', 1, $text, 1, $text, 1, ['a' => 1], $text, $text, $text, $text, $text, $text, $text, $text);
        (new SecuritySignalsRecorder(new SecuritySignalsLoggerMysqlRepository($pdo), $clock, $logger))
            ->record($text, 'WARNING', 'USER', 1, metadata: ['a' => 1], correlationId: $text, requestId: $text, routeName: $text, ipAddress: $text, userAgent: $text);
        (new BehaviorTraceRecorder(new BehaviorTraceWriterMysqlRepository($pdo), $clock, $logger))
            ->record($text, 'USER', 1, $text, 1, $text, $text, $text, $text, $text, ['a' => 1]);
        (new DiagnosticsTelemetryRecorder(new DiagnosticsTelemetryLoggerMysqlRepository($pdo), $clock, $logger))
            ->record($text, 'INFO', 'USER', 1, correlationId: $text, requestId: $text, routeName: $text, ipAddress: $text, userAgent: $text);
        (new DeliveryOperationsRecorder(new DeliveryOperationsLoggerMysqlRepository($pdo), $clock, $logger))
            ->record($text, $text, $text, actorType: $text, targetType: $text, correlationId: $text, requestId: $text, provider: $text, providerMessageId: $text, errorCode: $text, errorMessage: str_repeat($text, 20));
    }

    /** @return array<string, Closure(?DateTimeImmutable, ?DateTimeImmutable, ?int): int> */
    private function finders(PDO $pdo): array
    {
        return [
            'AuditTrail' => static fn (?DateTimeImmutable $at, ?DateTimeImmutable $cursorAt, ?int $id): int => count((new AuditTrailQueryMysqlRepository($pdo))->find(new AuditTrailQueryDTO(after: $at, before: $at, cursorOccurredAt: $cursorAt, cursorId: $id, limit: -5))),
            'BehaviorTrace' => static fn (?DateTimeImmutable $at, ?DateTimeImmutable $cursorAt, ?int $id): int => count((new BehaviorTraceQueryMysqlRepository($pdo))->find(new BehaviorTraceQueryDTO(after: $at, before: $at, cursorOccurredAt: $cursorAt, cursorId: $id, limit: -5))),
            'DeliveryOperations' => static fn (?DateTimeImmutable $at, ?DateTimeImmutable $cursorAt, ?int $id): int => count((new DeliveryOperationsQueryMysqlRepository($pdo))->find(new DeliveryOperationsQueryDTO(after: $at, before: $at, cursorOccurredAt: $cursorAt, cursorId: $id, limit: -5))),
            'DiagnosticsTelemetry' => static fn (?DateTimeImmutable $at, ?DateTimeImmutable $cursorAt, ?int $id): int => count((new DiagnosticsTelemetryQueryMysqlRepository($pdo))->find(new DiagnosticsTelemetryQueryDTO(after: $at, before: $at, cursorOccurredAt: $cursorAt, cursorId: $id, limit: -5))),
            'SecuritySignals' => static fn (?DateTimeImmutable $at, ?DateTimeImmutable $cursorAt, ?int $id): int => count((new SecuritySignalsQueryMysqlRepository($pdo))->find(new SecuritySignalsQueryDTO(after: $at, before: $at, cursorOccurredAt: $cursorAt, cursorId: $id, limit: -5))),
        ];
    }

    private function clock(): FixedClock
    {
        return new FixedClock(new DateTimeImmutable(self::LOCAL_TIME));
    }

    private function connection(): PDO
    {
        if ($this->pdo === null) {
            $this->fail('The integration connection is missing.');
        }

        return $this->pdo;
    }
}
