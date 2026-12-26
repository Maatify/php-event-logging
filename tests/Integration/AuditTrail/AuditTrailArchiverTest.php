<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Integration\AuditTrail;

use Closure;
use DateTimeImmutable;
use Maatify\EventLogging\AuditTrail\Exception\AuditTrailStorageException;
use Maatify\EventLogging\AuditTrail\Factory\AuditTrailFactory;
use Maatify\EventLogging\AuditTrail\Repository\Mysql\AuditTrailArchiveMysqlRepository;
use Maatify\EventLogging\AuditTrail\Service\AuditTrailArchiver;
use Maatify\EventLogging\Common\DTO\RetentionRunResultDTO;
use Maatify\EventLogging\Common\Repository\Mysql\EventArchive;
use Maatify\EventLogging\Common\Repository\Mysql\OwnTransaction;
use Maatify\EventLogging\Tests\Integration\Support\MysqlTestDatabase;
use Maatify\EventLogging\Tests\Support\FixedClock;
use PDO;
use PDOException;
use PDOStatement;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Moves and deletes old audit trail events on a real server. */
#[CoversClass(AuditTrailArchiver::class)]
#[CoversClass(AuditTrailArchiveMysqlRepository::class)]
#[CoversClass(EventArchive::class)]
#[CoversClass(OwnTransaction::class)]
final class AuditTrailArchiverTest extends TestCase
{
    private const string EVENTS = 'maa_event_logging_audit_trail';
    private const string ARCHIVE = 'maa_event_logging_audit_trail_archive';

    private PDO $pdo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo = MysqlTestDatabase::connect();
        MysqlTestDatabase::dropTables($this->pdo);
        foreach ([self::EVENTS, self::ARCHIVE] as $table) {
            $this->pdo->exec((string) file_get_contents(__DIR__ . "/../../../schema/schema.$table.sql"));
        }
    }

    protected function tearDown(): void
    {
        if (isset($this->pdo)) {
            MysqlTestDatabase::dropTables($this->pdo);
        }
        parent::tearDown();
    }

    /** @param array<int, mixed> $options */
    #[DataProvider('connections')]
    public function testArchivingMovesOnlyOlderEventsWithoutAChange(array $options): void
    {
        $this->pdo->exec('INSERT INTO ' . self::EVENTS . <<<'SQL'
             (id, event_id, actor_type, actor_id, event_key, entity_type, entity_id, subject_type, subject_id,
             referrer_route_name, referrer_path, referrer_host, correlation_id, request_id, route_name, ip_address, user_agent, metadata, occurred_at)
            VALUES (41, 'e41', 'user', 'Ab', 'عرض 🙂', 'doc', '7', 'customer', '9', 'from', '/path', 'host', 'corr', 'req', 'here', '::1', 'agent',
             '{"a": [1, 2.50, null], "ب": {}}', '2025-01-08 09:59:59.999999')
            SQL);
        $this->insert(42, '0000-01-01 00:00:00');
        $this->insert(43, '2025-01-08 10:00:00.000000');
        $this->insert(44, '2025-01-09 10:00:00');
        [, $old, , $new] = $before = $this->rows(self::EVENTS);

        $result = $this->archiver(MysqlTestDatabase::connect($options))->archive(2);

        $this->assertSame([2, false], [$result->events, $result->hasMore]);
        $this->assertSame([$before[0], $old], $this->rows(self::ARCHIVE));
        $this->assertSame([$before[2], $new], $this->rows(self::EVENTS));

        $again = $this->archiver()->archive(2);
        $this->assertSame([0, false], [$again->events, $again->hasMore]);
        $this->assertCount(2, $this->rows(self::ARCHIVE));
    }

    /** @return iterable<string, array{array<int, mixed>}> */
    public static function connections(): iterable
    {
        yield 'native statements' => [[]];
        yield 'emulated statements' => [[PDO::ATTR_EMULATE_PREPARES => true]];
        yield 'numbers as text' => [[PDO::ATTR_STRINGIFY_FETCHES => true]];
        yield 'silent errors' => [[PDO::ATTR_ERRMODE => PDO::ERRMODE_SILENT]];
    }

    public function testDeletingArchivedEventsLeavesTheOthers(): void
    {
        $this->insert(1, '2025-01-01 10:00:00', self::ARCHIVE);
        $this->insert(2, '2025-01-08 10:00:00', self::ARCHIVE);
        $this->insert(3, '2025-01-01 10:00:00');

        $result = $this->archiver()->deleteArchived(2);

        $this->assertSame([1, false], [$result->events, $result->hasMore]);
        $this->assertSame([[3], [2]], [$this->ids(self::EVENTS), $this->ids(self::ARCHIVE)]);
    }

    public function testDeletingWithoutArchivingNeedsNoArchiveTable(): void
    {
        $this->pdo->exec('DROP TABLE ' . self::ARCHIVE);
        $this->insert(1, '2025-01-01 10:00:00');
        $this->insert(2, '2025-01-08 10:00:00');

        $result = $this->archiver()->deleteWithoutArchiving(2);

        $this->assertSame([1, false], [$result->events, $result->hasMore]);
        $this->assertSame([2], $this->ids(self::EVENTS));
    }

    public function testALimitTakesTheOldestEventsFirst(): void
    {
        // The ID decides between equal times, and a higher ID can be older.
        foreach ([1 => '03', 2 => '02', 3 => '02', 4 => '01', 5 => '04'] as $id => $day) {
            $this->insert($id, "2025-01-$day 10:00:00");
        }

        $queries = [];
        $result = $this->archiver($this->connectionThatRecords($queries))->archive(2, 2);
        $this->assertSame([2, true], [$result->events, $result->hasMore]);
        $this->assertSame([2, 4], $this->ids(self::ARCHIVE));
        // MySQL happens to read the rows in this order, so the result alone does not prove that the query asks for it.
        $selections = array_values(array_filter($queries, static fn(string $query): bool => str_contains($query, ' FOR UPDATE')));
        $this->assertCount(1, $selections);
        $this->assertStringContainsString(' ORDER BY occurred_at, id LIMIT 2 ', $selections[0]);

        $result = $this->archiver()->archive(2, -5);
        $this->assertSame([1, true], [$result->events, $result->hasMore]);
        $this->assertSame([2, 3, 4], $this->ids(self::ARCHIVE));

        $result = $this->archiver()->archive(2, 2);
        $this->assertSame([2, false], [$result->events, $result->hasMore]);
        $this->assertSame([], $this->ids(self::EVENTS));
    }

    public function testARunHasSeveralBatchesAndAFailureKeepsThoseBeforeIt(): void
    {
        $this->insertMany(self::EVENTS);
        // The archive already has the ID of an event in the second batch.
        $this->insert(1500, '2025-01-01 00:00:00', self::ARCHIVE);

        try {
            $this->archiver()->archive(2);
            $this->fail('The run reported success.');
        } catch (AuditTrailStorageException $failure) {
            $this->assertStringStartsWith('Failed to move or delete old audit trail events: ', $failure->getMessage());
            $this->assertInstanceOf(PDOException::class, $failure->getPrevious());
        }
        $this->assertSame(range(1001, 2500), $this->ids(self::EVENTS));
        $this->assertSame([...range(1, 1000), 1500], $this->ids(self::ARCHIVE));

        $this->pdo->exec('DELETE FROM ' . self::ARCHIVE . ' WHERE id = 1500');
        $limited = $this->archiver()->archive(2, 1200);
        $this->assertSame([1200, true], [$limited->events, $limited->hasMore]);
        $this->assertSame([300, false], [($rest = $this->archiver()->archive(2))->events, $rest->hasMore]);
        $this->assertSame(range(1, 2500), $this->ids(self::ARCHIVE));
    }

    #[DataProvider('differentTables')]
    public function testADifferentArchiveTableStopsTheRun(string $change): void
    {
        $this->insert(1, '2025-01-01 10:00:00');
        $this->pdo->exec($change);

        try {
            $this->archiver()->archive(2);
            $this->fail('The run reported success.');
        } catch (AuditTrailStorageException $failure) {
            $this->assertStringContainsString('The columns of maa_event_logging_audit_trail_archive must exist and be the same', $failure->getMessage());
        }
        $this->assertSame([1], $this->ids(self::EVENTS));
    }

    /** @return iterable<string, array{string}> */
    public static function differentTables(): iterable
    {
        yield 'missing' => ['DROP TABLE ' . self::ARCHIVE];
        yield 'shorter column' => ['ALTER TABLE ' . self::ARCHIVE . ' MODIFY event_key VARCHAR(20) NOT NULL'];
        yield 'other collation' => ['ALTER TABLE ' . self::ARCHIVE . ' MODIFY actor_id VARCHAR(64) NULL'];
        yield 'required column' => ['ALTER TABLE ' . self::ARCHIVE . ' MODIFY route_name VARCHAR(255) NOT NULL'];
        yield 'column only in the original' => ['ALTER TABLE ' . self::EVENTS . ' ADD host_note INT NULL'];
        yield 'column only in the archive' => ['ALTER TABLE ' . self::ARCHIVE . ' ADD host_note INT NULL'];
    }

    public function testAColumnThatTheHostAddedToBothTablesIsMoved(): void
    {
        foreach ([self::ARCHIVE . ' ADD `host ``note` INT NULL FIRST', self::EVENTS . ' ADD `host ``note` INT NULL'] as $change) {
            $this->pdo->exec("ALTER TABLE $change");
        }
        $this->insert(1, '2025-01-01 10:00:00');
        $this->pdo->exec('UPDATE ' . self::EVENTS . ' SET `host ``note` = 5');

        $this->assertSame(1, $this->archiver()->archive(2)->events);
        $this->assertSame(5, $this->rows(self::ARCHIVE)[0]['host `note'] ?? null);
    }

    /** The test account sees only one database, and MySQL happens to sort the columns itself, so this checks the SQL. */
    public function testTheColumnsAreThoseOfTheOwnDatabaseInAFixedOrder(): void
    {
        $queries = [];
        $this->archiver($this->connectionThatRecords($queries))->archive(2);

        $columnQueries = array_values(array_filter($queries, static fn(string $query): bool => str_contains($query, 'information_schema')));
        $this->assertCount(1, $columnQueries);
        $this->assertStringContainsString(' WHERE TABLE_SCHEMA = DATABASE() AND ', $columnQueries[0]);
        $this->assertStringEndsWith(' ORDER BY COLUMN_NAME', $columnQueries[0]);
    }

    /** @param Closure(PDO): mixed $prepare */
    #[DataProvider('unusableConnections')]
    public function testAConnectionThatDoesNotCommitByItselfIsRefused(Closure $prepare): void
    {
        $this->insert(1, '2025-01-01 10:00:00');
        $this->insert(2, '2025-01-01 10:00:00', self::ARCHIVE);
        $pdo = MysqlTestDatabase::connect();
        $prepare($pdo);

        foreach (['archive', 'deleteArchived', 'deleteWithoutArchiving'] as $method) {
            try {
                $this->archiver($pdo)->{$method}(2);
                $this->fail("$method() reported success.");
            } catch (AuditTrailStorageException $failure) {
                $this->assertStringContainsString('needs a connection in autocommit mode without an open transaction', $failure->getMessage());
            }
        }
        $this->assertSame([[1], [2]], [$this->ids(self::EVENTS), $this->ids(self::ARCHIVE)]);
    }

    /** @return iterable<string, array{Closure(PDO): mixed}> */
    public static function unusableConnections(): iterable
    {
        yield 'open transaction' => [static fn(PDO $pdo): bool => $pdo->beginTransaction()];
        yield 'no autocommit' => [static fn(PDO $pdo): int|false => $pdo->exec('SET autocommit = 0')];
    }

    public function testAnEventThatAnotherConnectionHoldsIsSkippedAndReported(): void
    {
        foreach ([1, 2, 3] as $id) {
            $this->insert($id, "2025-01-0$id 10:00:00");
        }
        $other = MysqlTestDatabase::connect();
        $other->beginTransaction();
        $other->exec('DELETE FROM ' . self::EVENTS . ' WHERE id = 2');

        $result = $this->archiver()->archive(2);

        $this->assertSame([2, true], [$result->events, $result->hasMore]);
        $this->assertSame([1, 3], $this->ids(self::ARCHIVE));
        $other->rollBack();
        $this->assertSame(1, $this->archiver()->archive(2)->events);
    }

    public function testARecorderDoesNotWaitForARun(): void
    {
        $this->insert(1, '2025-01-01 10:00:00');
        $recorder = MysqlTestDatabase::connect();
        $recorder->exec('SET SESSION innodb_lock_wait_timeout = 1');
        $duringTheBatch = function () use ($recorder): void {
            // Both times touch the end of the range that the run has just searched.
            $this->insert(2, '2025-01-01 11:00:00', self::EVENTS, $recorder);
            $this->insert(3, '2025-01-10 10:00:00', self::EVENTS, $recorder);
        };

        $this->assertSame(2, $this->archiver($this->connectionThatRuns($duringTheBatch))->archive(2)->events);
        $this->assertSame([[3], [1, 2]], [$this->ids(self::EVENTS), $this->ids(self::ARCHIVE)]);
    }

    /**
     * With a full batch and current statistics, MySQL would rather scan a table of this size than use the IDs. The scan
     * would wait for rows that the run did not choose.
     */
    #[DataProvider('methods')]
    public function testAFullBatchDoesNotWaitForRowsThatItDidNotChoose(string $method, string $table): void
    {
        $this->insertMany($table);
        $other = MysqlTestDatabase::connect();
        $other->beginTransaction();
        $other->exec("UPDATE $table SET event_key = 'held' WHERE id = 2000");
        $this->insert(9000, '2025-01-10 10:00:00', $table, $other);
        $pdo = MysqlTestDatabase::connect();
        $pdo->exec('SET SESSION innodb_lock_wait_timeout = 1');

        $result = $this->archiver($pdo)->{$method}(2);

        $this->assertInstanceOf(RetentionRunResultDTO::class, $result);
        $this->assertSame([2499, true], [$result->events, $result->hasMore]);
        $other->rollBack();
        $this->assertSame([2000], $this->ids($table));
    }

    public function testASmallTableWithALargeIdDoesNotWaitEither(): void
    {
        $this->insert(1, '2025-01-01 10:00:00');
        $this->insert(5_000_000_000, '2025-01-01 10:00:00');
        $statement = $this->pdo->query('ANALYZE TABLE ' . self::EVENTS);
        $this->assertNotFalse($statement);
        $statement->fetchAll();
        $other = MysqlTestDatabase::connect();
        $other->beginTransaction();
        $other->exec('UPDATE ' . self::EVENTS . " SET event_key = 'held' WHERE id = 1");
        $pdo = MysqlTestDatabase::connect();
        $pdo->exec('SET SESSION innodb_lock_wait_timeout = 1');

        $this->assertSame(1, $this->archiver($pdo)->archive(2)->events);
        $other->rollBack();
        $this->assertSame([[1], [5_000_000_000]], [$this->ids(self::EVENTS), $this->ids(self::ARCHIVE)]);
    }

    /** The second run starts when the first one has copied its batch and is about to delete it. */
    #[DataProvider('methods')]
    public function testTwoRunsAtTheSameTimeShareTheEvents(string $method, string $table): void
    {
        $this->insertMany($table);
        $second = null;
        $pdo = $this->connectionThatRuns(function () use ($method, &$second): void {
            $pdo = MysqlTestDatabase::connect();
            $pdo->exec('SET SESSION innodb_lock_wait_timeout = 1');
            $second = $this->archiver($pdo)->{$method}(2, 1000);
        });

        $first = $this->archiver($pdo)->{$method}(2);

        $this->assertInstanceOf(RetentionRunResultDTO::class, $first);
        $this->assertInstanceOf(RetentionRunResultDTO::class, $second);
        $this->assertSame([1500, 1000], [$first->events, $second->events]);
        $this->assertSame([false, true], [$first->hasMore, $second->hasMore]);
        $this->assertSame([], $this->ids($table));
        $this->assertSame($method === 'archive' ? range(1, 2500) : [], $this->ids(self::ARCHIVE));
    }

    /** @return iterable<string, array{string, string}> */
    public static function methods(): iterable
    {
        yield 'archive' => ['archive', self::EVENTS];
        yield 'delete archived events' => ['deleteArchived', self::ARCHIVE];
        yield 'delete without archiving' => ['deleteWithoutArchiving', self::EVENTS];
    }

    /** @param list<string> $queries Receives every prepared query. */
    private function connectionThatRecords(array &$queries): PDO
    {
        return new class ($queries) extends PDO {
            /** @param list<string> $queries */
            public function __construct(private array &$queries)
            {
                parent::__construct((string) getenv('EVENT_LOGGING_TEST_MYSQL_DSN'), (string) getenv('EVENT_LOGGING_TEST_MYSQL_USER'), (string) getenv('EVENT_LOGGING_TEST_MYSQL_PASSWORD'));
            }

            /** @param array<int, mixed> $options */
            public function prepare(string $query, array $options = []): PDOStatement|false
            {
                $this->queries[] = $query;

                return parent::prepare($query, $options);
            }
        };
    }

    /** @param Closure(): void $duringTheBatch Runs once, before the first batch is deleted. */
    private function connectionThatRuns(Closure $duringTheBatch): PDO
    {
        return new class ($duringTheBatch) extends PDO {
            private bool $done = false;

            public function __construct(private readonly Closure $duringTheBatch)
            {
                parent::__construct((string) getenv('EVENT_LOGGING_TEST_MYSQL_DSN'), (string) getenv('EVENT_LOGGING_TEST_MYSQL_USER'), (string) getenv('EVENT_LOGGING_TEST_MYSQL_PASSWORD'));
            }

            /** @param array<int, mixed> $options */
            public function prepare(string $query, array $options = []): PDOStatement|false
            {
                if (! $this->done && str_starts_with($query, 'DELETE')) {
                    $this->done = true;
                    ($this->duringTheBatch)();
                }

                return parent::prepare($query, $options);
            }
        };
    }

    /** Adds 2500 old events and updates the statistics that MySQL uses to choose between an index and a scan. */
    private function insertMany(string $table): void
    {
        $this->pdo->exec('SET SESSION cte_max_recursion_depth = 5000');
        $this->pdo->exec("INSERT INTO $table (id, event_id, actor_type, event_key, entity_type, metadata, occurred_at)"
            . " WITH RECURSIVE n (i) AS (SELECT 1 UNION ALL SELECT i + 1 FROM n WHERE i < 2500) SELECT i, i, 'user', 'view', 'doc', '{}', '2025-01-01' + INTERVAL i SECOND FROM n");
        $statement = $this->pdo->query("ANALYZE TABLE $table");
        $this->assertNotFalse($statement);
        $statement->fetchAll();
    }

    private function archiver(?PDO $pdo = null): AuditTrailArchiver
    {
        return AuditTrailFactory::createArchiver($pdo ?? $this->pdo, new FixedClock(new DateTimeImmutable('2025-01-10T12:00:00+02:00')));
    }

    private function insert(int $id, string $occurredAt, string $table = self::EVENTS, ?PDO $pdo = null): void
    {
        ($pdo ?? $this->pdo)->exec("INSERT INTO $table (id, event_id, actor_type, event_key, entity_type, metadata, occurred_at)"
            . " VALUES ($id, 'event-$id', 'user', 'view', 'doc', '{}', '$occurredAt')");
    }

    /** @return list<int> */
    private function ids(string $table): array
    {
        return array_map(static function (array $row): int {
            self::assertIsInt($row['id']);

            return $row['id'];
        }, $this->rows($table));
    }

    /** @return list<array<string, mixed>> */
    private function rows(string $table): array
    {
        $statement = $this->pdo->query("SELECT * FROM $table ORDER BY id");
        $this->assertNotFalse($statement);
        /** @var list<array<string, mixed>> $rows */
        $rows = $statement->fetchAll();

        return $rows;
    }
}
