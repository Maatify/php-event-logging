<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Integration\SecuritySignals;

use DateTimeImmutable;
use DateTimeZone;
use Maatify\EventLogging\SecuritySignals\DTO\SecuritySignalRecordDTO;
use Maatify\EventLogging\SecuritySignals\Criteria\SecuritySignalsQueryDTO;
use Maatify\EventLogging\SecuritySignals\Repository\Mysql\SecuritySignalsWriterMysqlRepository;
use Maatify\EventLogging\SecuritySignals\Repository\Mysql\SecuritySignalsQueryMysqlRepository;
use Maatify\EventLogging\Tests\Integration\Support\MysqlTestDatabase;
use PDO;
use PHPUnit\Framework\TestCase;

final class SecuritySignalsQueryMysqlRepositoryTest extends TestCase
{
    private PDO $pdo;
    private SecuritySignalsWriterMysqlRepository $writer;
    private SecuritySignalsQueryMysqlRepository $query;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pdo = MysqlTestDatabase::connect();
        $schema = (string) file_get_contents(__DIR__ . '/../../../schema/schema.maa_event_logging_security_signals.sql');
        $this->pdo->exec('DROP TABLE IF EXISTS maa_event_logging_security_signals');
        $this->pdo->exec($schema);
        $this->pdo->exec('TRUNCATE TABLE maa_event_logging_security_signals');

        $this->writer = new SecuritySignalsWriterMysqlRepository($this->pdo);
        $this->query = new SecuritySignalsQueryMysqlRepository($this->pdo);
    }

    protected function tearDown(): void
    {
        if (isset($this->pdo)) {
            MysqlTestDatabase::dropTables($this->pdo);
        }
        parent::tearDown();
    }

    public function testCursorPaginationUsesNativePreparedStatementsAndIndependentActorFilters(): void
    {
        $now1 = new DateTimeImmutable('2024-01-01 10:00:00', new DateTimeZone('UTC'));
        $now2 = new DateTimeImmutable('2024-01-01 11:00:00', new DateTimeZone('UTC'));

        $this->writer->write(new SecuritySignalRecordDTO('evt-1', 'anon', null, 'login', 'INFO', null, null, null, null, null, '[]', $now1));
        $this->writer->write(new SecuritySignalRecordDTO('evt-2', 'anon', '20', 'login', 'INFO', null, null, null, null, null, '[]', $now2));
        $this->writer->write(new SecuritySignalRecordDTO('evt-3', 'anon', '20', 'login', 'INFO', null, null, null, null, null, '[]', $now2));

        $this->assertFalse((bool) $this->pdo->getAttribute(PDO::ATTR_EMULATE_PREPARES));
        $this->assertSame(['evt-3', 'evt-2'], array_map(
            static fn($item): string => $item->eventId,
            $this->query->find(new SecuritySignalsQueryDTO(actorId: 20)),
        ));

        $res1 = $this->query->find(new SecuritySignalsQueryDTO(limit: 1));
        $this->assertSame('evt-3', $res1[0]->eventId);

        $res2 = $this->query->find(new SecuritySignalsQueryDTO(
            cursorOccurredAt: $res1[0]->occurredAt,
            cursorId: $res1[0]->id,
            limit: 1,
        ));
        $this->assertSame('evt-2', $res2[0]->eventId);

        $this->pdo->beginTransaction();
        $this->query->find(new SecuritySignalsQueryDTO(limit: 1));
        $this->assertTrue($this->pdo->inTransaction());
        $this->pdo->rollBack();
    }
}
