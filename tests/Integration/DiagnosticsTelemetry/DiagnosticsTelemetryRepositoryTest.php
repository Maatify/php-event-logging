<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Integration\DiagnosticsTelemetry;

use DateTimeImmutable;
use DateTimeZone;
use Maatify\EventLogging\DiagnosticsTelemetry\DTO\DiagnosticsTelemetryRecordDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\Criteria\DiagnosticsTelemetryQueryDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\Repository\Mysql\DiagnosticsTelemetryWriterMysqlRepository;
use Maatify\EventLogging\DiagnosticsTelemetry\Repository\Mysql\DiagnosticsTelemetryQueryMysqlRepository;
use Maatify\EventLogging\Tests\Integration\Support\MysqlTestDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DiagnosticsTelemetryWriterMysqlRepository::class)]
#[CoversClass(DiagnosticsTelemetryQueryMysqlRepository::class)]
final class DiagnosticsTelemetryRepositoryTest extends TestCase
{
    private \PDO $pdo;
    private DiagnosticsTelemetryWriterMysqlRepository $writer;
    private DiagnosticsTelemetryQueryMysqlRepository $query;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pdo = MysqlTestDatabase::connect();

        $this->resetSchema();
        $this->writer = new DiagnosticsTelemetryWriterMysqlRepository($this->pdo);
        $this->query = new DiagnosticsTelemetryQueryMysqlRepository($this->pdo);
    }

    protected function tearDown(): void
    {
        if (isset($this->pdo)) {
            MysqlTestDatabase::dropTables($this->pdo);
        }
        parent::tearDown();
    }

    private function resetSchema(): void
    {
        $schema = file_get_contents(__DIR__ . '/../../../schema/schema.maa_event_logging_diagnostics_telemetry.sql');
        if (! is_string($schema) || $schema === '') {
            throw new \RuntimeException('Failed to read DiagnosticsTelemetry schema.');
        }

        $this->pdo->exec('DROP TABLE IF EXISTS maa_event_logging_diagnostics_telemetry;');
        $this->pdo->exec($schema);
    }

    public function testWriteAndQueryRoundtrip(): void
    {
        $now = new DateTimeImmutable('2024-01-01 10:00:00', new DateTimeZone('UTC'));

        $actorType = 'SYSTEM';

        $severity = 'INFO';

        $recordDto = new DiagnosticsTelemetryRecordDTO(
            eventId: 'diag-event-1',
            eventKey: 'http.request',
            severity: $severity,
            actorType: $actorType,
            actorId: '2',
            correlationId: 'corr-diag',
            requestId: 'req-diag',
            routeName: 'api_status',
            ipAddress: '10.0.0.1',
            userAgent: 'Curl',
            occurredAt: $now,
            durationMs: 150,
            metadata: '{"status":200}',
        );

        $this->writer->write($recordDto);

        $queryDto = new DiagnosticsTelemetryQueryDTO(
            eventKey: 'http.request',
            actorType: 'SYSTEM',
            severity: 'INFO',
        );

        $results = $this->query->find($queryDto);
        $this->assertCount(1, $results);

        $viewDto = $results[0];
        $this->assertGreaterThan(0, $viewDto->id);
        $this->assertSame('diag-event-1', $viewDto->eventId);
        $this->assertSame('http.request', $viewDto->eventKey);
        $this->assertSame('INFO', $viewDto->severity);
        $this->assertSame('SYSTEM', $viewDto->actorType);
        $this->assertSame('2', $viewDto->actorId);
        $this->assertSame('corr-diag', $viewDto->correlationId);
        $this->assertSame(150, $viewDto->durationMs);
        $this->assertSame(['status' => 200], $viewDto->metadata);
        $this->assertEquals($now, $viewDto->occurredAt);
    }

    public function testCursorPagination(): void
    {
        $now1 = new DateTimeImmutable('2024-01-01 10:00:00', new DateTimeZone('UTC'));
        $now2 = new DateTimeImmutable('2024-01-01 11:00:00', new DateTimeZone('UTC'));

        $actorType = 'SYSTEM';

        $severity = 'INFO';


        $dto1 = new DiagnosticsTelemetryRecordDTO('evt-1', 'sys.act', $severity, $actorType, '1', null, null, null, null, null, null, '{}', $now1);
        $dto2 = new DiagnosticsTelemetryRecordDTO('evt-2', 'sys.act', $severity, $actorType, '1', null, null, null, null, null, null, '{}', $now2);
        $dto3 = new DiagnosticsTelemetryRecordDTO('evt-3', 'sys.act', $severity, $actorType, '1', null, null, null, null, null, null, '{}', $now2);

        $this->writer->write($dto1);
        $this->writer->write($dto2);
        $this->writer->write($dto3);

        $query1 = new DiagnosticsTelemetryQueryDTO(limit: 1);
        $res1 = $this->query->find($query1);
        $this->assertCount(1, $res1);
        $this->assertSame('evt-3', $res1[0]->eventId);

        $stmt = $this->pdo->query("SELECT id FROM maa_event_logging_diagnostics_telemetry WHERE event_id = 'evt-3'");
        if ($stmt === false) {
            $this->fail('Failed to execute PDO query.');
        }
        $evt3Id = (int) $stmt->fetchColumn();

        $query2 = new DiagnosticsTelemetryQueryDTO(
            cursorOccurredAt: $res1[0]->occurredAt,
            cursorId: $evt3Id,
            limit: 1,
        );
        $res2 = $this->query->find($query2);
        $this->assertCount(1, $res2);
        $this->assertSame('evt-2', $res2[0]->eventId);

        $stmt = $this->pdo->query("SELECT id FROM maa_event_logging_diagnostics_telemetry WHERE event_id = 'evt-2'");
        if ($stmt === false) {
            $this->fail('Failed to execute PDO query.');
        }
        $evt2Id = (int) $stmt->fetchColumn();

        $query3 = new DiagnosticsTelemetryQueryDTO(
            cursorOccurredAt: $res2[0]->occurredAt,
            cursorId: $evt2Id,
            limit: 1,
        );
        $res3 = $this->query->find($query3);
        $this->assertCount(1, $res3);
        $this->assertSame('evt-1', $res3[0]->eventId);
    }

    public function testReadReturnsEventsInAscendingOrder(): void
    {
        $now1 = new DateTimeImmutable('2024-01-01 10:00:00', new DateTimeZone('UTC'));
        $now2 = new DateTimeImmutable('2024-01-01 11:00:00', new DateTimeZone('UTC'));

        $actorType = 'SYSTEM';

        $severity = 'INFO';


        $dto1 = new DiagnosticsTelemetryRecordDTO('evt-1', 'sys.act', $severity, $actorType, '1', null, null, null, null, null, null, '{}', $now1);
        $dto2 = new DiagnosticsTelemetryRecordDTO('evt-2', 'sys.act', $severity, $actorType, '1', null, null, null, null, null, null, '{}', $now2);
        $dto3 = new DiagnosticsTelemetryRecordDTO('evt-3', 'sys.act', $severity, $actorType, '1', null, null, null, null, null, null, '{}', $now2);

        $this->writer->write($dto1);
        $this->writer->write($dto2);
        $this->writer->write($dto3);

        $res1 = iterator_to_array($this->query->read(null, 1));
        $this->assertCount(1, $res1);
        $this->assertSame('evt-1', $res1[0]->eventId);

        $stmt = $this->pdo->query("SELECT id FROM maa_event_logging_diagnostics_telemetry WHERE event_id = 'evt-1'");
        if ($stmt === false) {
            $this->fail('Failed to execute PDO query.');
        }
        $evt1Id = (int) $stmt->fetchColumn();

        $cursor1 = new \Maatify\EventLogging\DiagnosticsTelemetry\Criteria\DiagnosticsTelemetryCursorDTO(
            lastOccurredAt: $res1[0]->occurredAt,
            lastId: $evt1Id,
        );
        $res2 = iterator_to_array($this->query->read($cursor1, 1));
        $this->assertCount(1, $res2);
        $this->assertSame('evt-2', $res2[0]->eventId);

        $stmt2 = $this->pdo->query("SELECT id FROM maa_event_logging_diagnostics_telemetry WHERE event_id = 'evt-2'");
        if ($stmt2 === false) {
            $this->fail('Failed to execute PDO query.');
        }
        $evt2Id = (int) $stmt2->fetchColumn();

        $cursor2 = new \Maatify\EventLogging\DiagnosticsTelemetry\Criteria\DiagnosticsTelemetryCursorDTO(
            lastOccurredAt: $res2[0]->occurredAt,
            lastId: $evt2Id,
        );
        $res3 = iterator_to_array($this->query->read($cursor2, 1));
        $this->assertCount(1, $res3);
        $this->assertSame('evt-3', $res3[0]->eventId);
    }

    public function testItPreservesCallerOwnedTransaction(): void
    {
        $now = new DateTimeImmutable('2024-01-01 10:00:00', new DateTimeZone('UTC'));
        $actorType = 'SYSTEM';
        $severity = 'INFO';

        $dto = new DiagnosticsTelemetryRecordDTO('tx-evt', 'sys.tx', $severity, $actorType, '1', null, null, null, null, null, null, '{}', $now);

        $this->pdo->beginTransaction();

        $this->writer->write($dto);

        $query = new DiagnosticsTelemetryQueryDTO(eventKey: 'sys.tx');
        $res1 = $this->query->find($query);
        $this->assertCount(1, $res1);
        $this->assertSame('tx-evt', $res1[0]->eventId);

        $this->pdo->rollBack();

        $res2 = $this->query->find($query);
        $this->assertCount(0, $res2);
    }
}
