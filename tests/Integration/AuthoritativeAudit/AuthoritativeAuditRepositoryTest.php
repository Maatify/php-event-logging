<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Integration\AuthoritativeAudit;

use DateTimeImmutable;
use DateTimeZone;
use Maatify\EventLogging\AuthoritativeAudit\DTO\AuthoritativeAuditOutboxWriteDTO;
use Maatify\EventLogging\AuthoritativeAudit\Criteria\AuthoritativeAuditQueryDTO;
use Maatify\EventLogging\AuthoritativeAudit\Factory\AuthoritativeAuditFactory;
use Maatify\EventLogging\AuthoritativeAudit\Repository\Mysql\AuthoritativeAuditOutboxWriterMysqlRepository;
use Maatify\EventLogging\AuthoritativeAudit\Repository\Mysql\AuthoritativeAuditQueryMysqlRepository;
use Maatify\EventLogging\Tests\Integration\Support\MysqlTestDatabase;
use Maatify\EventLogging\Tests\Support\FixedClock;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(AuthoritativeAuditOutboxWriterMysqlRepository::class)]
#[CoversClass(AuthoritativeAuditQueryMysqlRepository::class)]
final class AuthoritativeAuditRepositoryTest extends TestCase
{
    private PDO $pdo;
    private AuthoritativeAuditOutboxWriterMysqlRepository $writer;
    private AuthoritativeAuditQueryMysqlRepository $query;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pdo = MysqlTestDatabase::connect();

        $this->resetSchema();
        $this->writer = new AuthoritativeAuditOutboxWriterMysqlRepository($this->pdo);
        $this->query = new AuthoritativeAuditQueryMysqlRepository($this->pdo);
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
        $schema = file_get_contents(__DIR__ . '/../../../schema/schema.maa_event_logging_authoritative_audit.sql');
        if (! is_string($schema) || $schema === '') {
            throw new RuntimeException('Failed to read AuthoritativeAudit schema.');
        }

        $this->pdo->exec('DROP TABLE IF EXISTS maa_event_logging_authoritative_audit_log;');
        $this->pdo->exec('DROP TABLE IF EXISTS maa_event_logging_authoritative_audit_pending;');
        $this->pdo->exec('DROP TABLE IF EXISTS maa_event_logging_authoritative_audit_outbox;');
        $this->pdo->exec($schema);
    }

    public function testWriteAndQueryRoundtrip(): void
    {
        $now = new DateTimeImmutable('2024-01-01 10:00:00', new DateTimeZone('UTC'));

        $writeDto = new AuthoritativeAuditOutboxWriteDTO(
            eventId: 'event-123',
            actorType: 'admin',
            actorId: '42',
            action: 'update_user',
            targetType: 'user',
            targetId: '100',
            riskLevel: 'HIGH',
            payload: ['old_name' => 'John', 'new_name' => 'Jane'],
            correlationId: 'corr-xyz',
            createdAt: $now,
        );

        $this->writer->write($writeDto);

        $this->copyToLog();

        $queryDto = new AuthoritativeAuditQueryDTO(
            actorType: 'admin',
            actorId: 42,
            action: 'update_user',
        );

        $results = $this->query->find($queryDto);
        $this->assertCount(1, $results);

        $viewDto = $results[0];
        $this->assertSame('event-123', $viewDto->eventId);
        $this->assertSame('admin', $viewDto->actorType);
        $this->assertSame('42', $viewDto->actorId);
        $this->assertSame('update_user', $viewDto->action);
        $this->assertSame('user', $viewDto->targetType);
        $this->assertSame('100', $viewDto->targetId);
        $this->assertEquals(['old_name' => 'John', 'new_name' => 'Jane'], $viewDto->changes);
        $this->assertSame('corr-xyz', $viewDto->correlationId);
        $this->assertEquals($now, $viewDto->occurredAt);
    }

    public function testCorruptJsonMapsToNullSafely(): void
    {
        $now = new DateTimeImmutable('2024-01-01 10:00:00', new DateTimeZone('UTC'));

        // Change column type to permit invalid text insertion on real MySQL
        $this->pdo->exec("ALTER TABLE maa_event_logging_authoritative_audit_log MODIFY COLUMN changes LONGTEXT NULL");

        $stmt = $this->pdo->prepare("
            INSERT INTO maa_event_logging_authoritative_audit_log
            (risk_level, event_id, actor_type, actor_id, action, target_type, target_id, changes, correlation_id, occurred_at)
            VALUES ('HIGH', ?, ?, ?, ?, ?, ?, 'invalid-json', ?, ?)
        ");

        $stmt->execute([
            'event-corrupt',
            'system',
            1,
            'test_action',
            'target',
            2,
            'corr-1',
            $now->format('Y-m-d H:i:s.u'),
        ]);

        $queryDto = new AuthoritativeAuditQueryDTO(
            action: 'test_action',
        );

        $results = $this->query->find($queryDto);
        $this->assertCount(1, $results);

        $viewDto = $results[0];
        $this->assertSame('event-corrupt', $viewDto->eventId);
        $this->assertNull($viewDto->changes);
    }

    public function testCursorPagination(): void
    {
        $now1 = new DateTimeImmutable('2024-01-01 10:00:00', new DateTimeZone('UTC'));
        $now2 = new DateTimeImmutable('2024-01-01 11:00:00', new DateTimeZone('UTC'));

        $dto1 = new AuthoritativeAuditOutboxWriteDTO('evt-1', 'admin', '1', 'action', 'tgt', '1', 'LOW', [], 'corr', $now1);
        $dto2 = new AuthoritativeAuditOutboxWriteDTO('evt-2', 'admin', '1', 'action', 'tgt', '1', 'LOW', [], 'corr', $now2);
        $dto3 = new AuthoritativeAuditOutboxWriteDTO('evt-3', 'admin', '1', 'action', 'tgt', '1', 'LOW', [], 'corr', $now2); // Same timestamp as dto2

        $this->writer->write($dto1);
        $this->copyToLog();
        $this->writer->write($dto2);
        $this->copyToLog();
        $this->writer->write($dto3);
        $this->copyToLog(); // This will have a higher auto-increment ID than dto2

        // Query limit 1
        $query1 = new AuthoritativeAuditQueryDTO(limit: 1);
        $res1 = $this->query->find($query1);
        $this->assertCount(1, $res1);
        $this->assertSame('evt-3', $res1[0]->eventId); // Ordered by time desc, id desc (evt-3 is latest ID among same time)

        // Page 2
        $query2 = new AuthoritativeAuditQueryDTO(
            cursorOccurredAt: $res1[0]->occurredAt,
            cursorId: $res1[0]->id,
            limit: 1,
        );
        $res2 = $this->query->find($query2);
        $this->assertCount(1, $res2);
        $this->assertSame('evt-2', $res2[0]->eventId);

        // Page 3
        $query3 = new AuthoritativeAuditQueryDTO(
            cursorOccurredAt: $res2[0]->occurredAt,
            cursorId: $res2[0]->id,
            limit: 1,
        );
        $res3 = $this->query->find($query3);
        $this->assertCount(1, $res3);
        $this->assertSame('evt-1', $res3[0]->eventId);
    }

    public function testPrimitiveRepositoryDoesNotOwnTransactions(): void
    {
        $now = new DateTimeImmutable('2024-01-01 10:00:00', new DateTimeZone('UTC'));
        $dto1 = new AuthoritativeAuditOutboxWriteDTO('evt-1', 'admin', '1', 'action', 'tgt', '1', 'LOW', [], 'corr', $now);
        $this->writer->write($dto1);
        $this->copyToLog();

        $this->pdo->beginTransaction();
        $queryDto = new AuthoritativeAuditQueryDTO(limit: 1);
        $res = $this->query->find($queryDto);
        $this->assertCount(1, $res);
        $this->assertTrue($this->pdo->inTransaction());
        $this->pdo->commit();
    }

    private function copyToLog(): void
    {
        AuthoritativeAuditFactory::createOutboxWorker($this->pdo, new FixedClock())->run();
    }
}
