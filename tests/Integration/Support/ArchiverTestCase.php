<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Integration\Support;

use Closure;
use DateTimeImmutable;
use Maatify\EventLogging\Common\DTO\RetentionRunResultDTO;
use Maatify\EventLogging\Exception\RowHydrationException;
use Maatify\EventLogging\Tests\Support\FixedClock;
use PDO;
use PDOException;
use PDOStatement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * Moves and deletes old events of one domain on a real server. Each domain runs all of these tests with its own archiver
 * and tables.
 */
abstract class ArchiverTestCase extends TestCase
{
    /** The original table. The archive table has the same name with `_archive`. */
    abstract protected static function table(): string;

    /** @return array<string, string> SQL values of the required columns, except `id`, `event_id` and `occurred_at`. */
    abstract protected static function requiredValues(): array;

    /** The column with the name of the event, which accepts at least 128 characters. */
    abstract protected static function nameColumn(): string;

    /** @return class-string<Throwable> */
    abstract protected static function storageException(): string;

    /** The columns and values of an event with the ID 41 from 2025-01-08 09:59:59.999999 UTC, with a value in every column. */
    abstract protected static function completeEvent(): string;

    /** @return non-empty-string The start of the message of every storage failure. */
    abstract protected static function failureMessage(): string;

    /** @param string $method `archive`, `deleteArchived` or `deleteWithoutArchiving` */
    abstract protected function callArchiver(PDO $pdo, FixedClock $clock, string $method, int $olderThanDays, ?int $limit): RetentionRunResultDTO;

    private PDO $pdo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo = MysqlTestDatabase::connect();
        MysqlTestDatabase::dropTables($this->pdo);
        foreach ([static::table(), self::archiveTable()] as $table) {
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
        $this->pdo->exec('INSERT INTO ' . static::table() . ' ' . static::completeEvent());
        $this->insert(42, '0000-01-01 00:00:00');
        $this->insert(43, '2025-01-08 10:00:00.000000');
        $this->insert(44, '2025-01-09 10:00:00');
        [, $old, , $new] = $before = $this->rows(static::table());
        $this->assertNotContains(null, $before[0]);

        $result = $this->runArchiver('archive', 2, null, MysqlTestDatabase::connect($options));

        $this->assertSame([2, false], [$result->events, $result->hasMore]);
        $this->assertSame([$before[0], $old], $this->rows(self::archiveTable()));
        $this->assertSame([$before[2], $new], $this->rows(static::table()));

        $again = $this->runArchiver('archive', 2);
        $this->assertSame([0, false], [$again->events, $again->hasMore]);
        $this->assertCount(2, $this->rows(self::archiveTable()));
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
        $this->insert(1, '2025-01-01 10:00:00', self::archiveTable());
        $this->insert(2, '2025-01-08 10:00:00', self::archiveTable());
        $this->insert(3, '2025-01-01 10:00:00');

        $result = $this->runArchiver('deleteArchived', 2);

        $this->assertSame([1, false], [$result->events, $result->hasMore]);
        $this->assertSame([[3], [2]], [$this->ids(static::table()), $this->ids(self::archiveTable())]);
    }

    public function testDeletingWithoutArchivingNeedsNoArchiveTable(): void
    {
        $this->pdo->exec('DROP TABLE ' . self::archiveTable());
        $this->insert(1, '2025-01-01 10:00:00');
        $this->insert(2, '2025-01-08 10:00:00');

        $result = $this->runArchiver('deleteWithoutArchiving', 2);

        $this->assertSame([1, false], [$result->events, $result->hasMore]);
        $this->assertSame([2], $this->ids(static::table()));
    }

    public function testALimitTakesTheOldestEventsFirst(): void
    {
        // The ID decides between equal times, and a higher ID can be older.
        foreach ([1 => '03', 2 => '02', 3 => '02', 4 => '01', 5 => '04'] as $id => $day) {
            $this->insert($id, "2025-01-$day 10:00:00");
        }

        $queries = [];
        $result = $this->runArchiver('archive', 2, 2, $this->connectionThatRecords($queries));
        $this->assertSame([2, true], [$result->events, $result->hasMore]);
        $this->assertSame([2, 4], $this->ids(self::archiveTable()));
        // MySQL happens to read the rows in this order, so the result alone does not prove that the query asks for it.
        $selections = array_values(array_filter($queries, static fn(string $query): bool => str_contains($query, ' FOR UPDATE')));
        $this->assertCount(1, $selections);
        $this->assertStringContainsString(' ORDER BY occurred_at, id LIMIT 2 ', $selections[0]);

        $result = $this->runArchiver('archive', 2, -5);
        $this->assertSame([1, true], [$result->events, $result->hasMore]);
        $this->assertSame([2, 3, 4], $this->ids(self::archiveTable()));

        $result = $this->runArchiver('archive', 2, 2);
        $this->assertSame([2, false], [$result->events, $result->hasMore]);
        $this->assertSame([], $this->ids(static::table()));
    }

    public function testARunHasSeveralBatchesAndAFailureKeepsThoseBeforeIt(): void
    {
        $this->insertMany(static::table());
        // The archive already has the ID of an event in the second batch.
        $this->insert(1500, '2025-01-01 00:00:00', self::archiveTable());

        $failure = $this->failureOf('archive');
        $this->assertStringStartsWith(static::failureMessage(), $failure->getMessage());
        $this->assertInstanceOf(PDOException::class, $failure->getPrevious());
        $this->assertSame(range(1001, 2500), $this->ids(static::table()));
        $this->assertSame([...range(1, 1000), 1500], $this->ids(self::archiveTable()));

        $this->pdo->exec('DELETE FROM ' . self::archiveTable() . ' WHERE id = 1500');
        $limited = $this->runArchiver('archive', 2, 1200);
        $this->assertSame([1200, true], [$limited->events, $limited->hasMore]);
        $this->assertSame([300, false], [($rest = $this->runArchiver('archive', 2))->events, $rest->hasMore]);
        $this->assertSame(range(1, 2500), $this->ids(self::archiveTable()));
    }

    #[DataProvider('methods')]
    public function testAnIdThatPhpCannotHoldStopsTheRun(string $method, string $table): void
    {
        $this->insert(1, '2025-01-01 10:00:00', $table);
        $this->pdo->exec("UPDATE $table SET id = 18446744073709551615");

        $failure = $this->failureOf($method);

        $this->assertStringStartsWith(static::failureMessage(), $failure->getMessage());
        $this->assertInstanceOf(RowHydrationException::class, $failure->getPrevious());
        $this->assertCount(1, $this->rows($table));
    }

    #[DataProvider('differentTables')]
    public function testADifferentArchiveTableStopsTheRun(string $change): void
    {
        $this->insert(1, '2025-01-01 10:00:00');
        $this->pdo->exec($change);

        $this->assertStringContainsString('The columns of ' . self::archiveTable() . ' must exist and be the same', $this->failureOf('archive')->getMessage());
        $this->assertSame([1], $this->ids(static::table()));
    }

    /** @return iterable<string, array{string}> */
    public static function differentTables(): iterable
    {
        yield 'missing' => ['DROP TABLE ' . self::archiveTable()];
        yield 'shorter column' => ['ALTER TABLE ' . self::archiveTable() . ' MODIFY ' . static::nameColumn() . ' VARCHAR(20) NOT NULL'];
        yield 'other collation' => ['ALTER TABLE ' . self::archiveTable() . ' MODIFY actor_id VARCHAR(64) NULL'];
        yield 'required column' => ['ALTER TABLE ' . self::archiveTable() . ' MODIFY route_name VARCHAR(255) NOT NULL'];
        yield 'column only in the original' => ['ALTER TABLE ' . static::table() . ' ADD host_note INT NULL'];
        yield 'column only in the archive' => ['ALTER TABLE ' . self::archiveTable() . ' ADD host_note INT NULL'];
    }

    public function testAColumnThatTheHostAddedToBothTablesIsMoved(): void
    {
        foreach ([self::archiveTable() . ' ADD `host ``note` INT NULL FIRST', static::table() . ' ADD `host ``note` INT NULL'] as $change) {
            $this->pdo->exec("ALTER TABLE $change");
        }
        $this->insert(1, '2025-01-01 10:00:00');
        $this->pdo->exec('UPDATE ' . static::table() . ' SET `host ``note` = 5');

        $this->assertSame(1, $this->runArchiver('archive', 2)->events);
        $this->assertSame(5, $this->rows(self::archiveTable())[0]['host `note'] ?? null);
    }

    /** The test account sees only one database, and MySQL happens to sort the columns itself, so this checks the SQL. */
    public function testTheColumnsAreThoseOfTheOwnDatabaseInAFixedOrder(): void
    {
        $queries = [];
        $this->runArchiver('archive', 2, null, $this->connectionThatRecords($queries));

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
        $this->insert(2, '2025-01-01 10:00:00', self::archiveTable());
        $pdo = MysqlTestDatabase::connect();
        $prepare($pdo);

        foreach (['archive', 'deleteArchived', 'deleteWithoutArchiving'] as $method) {
            $this->assertStringContainsString('needs a connection in autocommit mode without an open transaction', $this->failureOf($method, $pdo)->getMessage());
        }
        $this->assertSame([[1], [2]], [$this->ids(static::table()), $this->ids(self::archiveTable())]);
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
        $other->exec('DELETE FROM ' . static::table() . ' WHERE id = 2');

        $result = $this->runArchiver('archive', 2);

        $this->assertSame([2, true], [$result->events, $result->hasMore]);
        $this->assertSame([1, 3], $this->ids(self::archiveTable()));
        $other->rollBack();
        $this->assertSame(1, $this->runArchiver('archive', 2)->events);
    }

    public function testARecorderDoesNotWaitForARun(): void
    {
        $this->insert(1, '2025-01-01 10:00:00');
        $recorder = MysqlTestDatabase::connect();
        $recorder->exec('SET SESSION innodb_lock_wait_timeout = 1');
        $duringTheBatch = function () use ($recorder): void {
            // Both times touch the end of the range that the run has just searched.
            $this->insert(2, '2025-01-01 11:00:00', static::table(), $recorder);
            $this->insert(3, '2025-01-10 10:00:00', static::table(), $recorder);
        };

        $this->assertSame(2, $this->runArchiver('archive', 2, null, $this->connectionThatRuns($duringTheBatch))->events);
        $this->assertSame([[3], [1, 2]], [$this->ids(static::table()), $this->ids(self::archiveTable())]);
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
        $other->exec("UPDATE $table SET " . static::nameColumn() . " = 'held' WHERE id = 2000");
        $this->insert(9000, '2025-01-10 10:00:00', $table, $other);
        $pdo = MysqlTestDatabase::connect();
        $pdo->exec('SET SESSION innodb_lock_wait_timeout = 1');

        $result = $this->runArchiver($method, 2, null, $pdo);

        $this->assertSame([2499, true], [$result->events, $result->hasMore]);
        $other->rollBack();
        $this->assertSame([2000], $this->ids($table));
    }

    public function testASmallTableWithALargeIdDoesNotWaitEither(): void
    {
        $this->insert(1, '2025-01-01 10:00:00');
        $this->insert(5_000_000_000, '2025-01-01 10:00:00');
        $statement = $this->pdo->query('ANALYZE TABLE ' . static::table());
        $this->assertNotFalse($statement);
        $statement->fetchAll();
        $other = MysqlTestDatabase::connect();
        $other->beginTransaction();
        $other->exec('UPDATE ' . static::table() . ' SET ' . static::nameColumn() . " = 'held' WHERE id = 1");
        $pdo = MysqlTestDatabase::connect();
        $pdo->exec('SET SESSION innodb_lock_wait_timeout = 1');

        $this->assertSame(1, $this->runArchiver('archive', 2, null, $pdo)->events);
        $other->rollBack();
        $this->assertSame([[1], [5_000_000_000]], [$this->ids(static::table()), $this->ids(self::archiveTable())]);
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
            $second = $this->runArchiver($method, 2, 1000, $pdo);
        });

        $first = $this->runArchiver($method, 2, null, $pdo);

        $this->assertInstanceOf(RetentionRunResultDTO::class, $second);
        $this->assertSame([1500, 1000], [$first->events, $second->events]);
        $this->assertSame([false, true], [$first->hasMore, $second->hasMore]);
        $this->assertSame([], $this->ids($table));
        $this->assertSame($method === 'archive' ? range(1, 2500) : [], $this->ids(self::archiveTable()));
    }

    /** @return iterable<string, array{string, string}> */
    public static function methods(): iterable
    {
        yield 'archive' => ['archive', static::table()];
        yield 'delete archived events' => ['deleteArchived', self::archiveTable()];
        yield 'delete without archiving' => ['deleteWithoutArchiving', static::table()];
    }

    /** @param list<string> $queries Receives every prepared query. */
    private function connectionThatRecords(array &$queries): PDO
    {
        return new class ($queries) extends PDO {
            /** @param list<string> $queries */
            public function __construct(public array &$queries)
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
        $this->pdo->exec("INSERT INTO $table (id, event_id, occurred_at, " . implode(', ', array_keys(static::requiredValues())) . ')'
            . " WITH RECURSIVE n (i) AS (SELECT 1 UNION ALL SELECT i + 1 FROM n WHERE i < 2500) SELECT i, i, '2025-01-01' + INTERVAL i SECOND, "
            . implode(', ', static::requiredValues()) . ' FROM n');
        $statement = $this->pdo->query("ANALYZE TABLE $table");
        $this->assertNotFalse($statement);
        $statement->fetchAll();
    }

    private static function archiveTable(): string
    {
        return static::table() . '_archive';
    }

    private function runArchiver(string $method, int $olderThanDays, ?int $limit = null, ?PDO $pdo = null): RetentionRunResultDTO
    {
        return $this->callArchiver($pdo ?? $this->pdo, new FixedClock(new DateTimeImmutable('2025-01-10T12:00:00+02:00')), $method, $olderThanDays, $limit);
    }

    /** Runs the archiver, which must throw the storage exception of the domain. */
    private function failureOf(string $method, ?PDO $pdo = null): Throwable
    {
        try {
            $this->runArchiver($method, 2, null, $pdo);
        } catch (Throwable $failure) {
            $this->assertInstanceOf(static::storageException(), $failure);

            return $failure;
        }

        $this->fail("$method() reported success.");
    }

    private function insert(int $id, string $occurredAt, ?string $table = null, ?PDO $pdo = null): void
    {
        $table ??= static::table();
        ($pdo ?? $this->pdo)->exec("INSERT INTO $table (id, event_id, occurred_at, " . implode(', ', array_keys(static::requiredValues())) . ')'
            . " VALUES ($id, 'event-$id', '$occurredAt', " . implode(', ', static::requiredValues()) . ')');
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
