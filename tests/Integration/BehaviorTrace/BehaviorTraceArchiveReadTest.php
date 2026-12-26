<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Integration\BehaviorTrace;

use DateTimeImmutable;
use DateTimeZone;
use Maatify\EventLogging\BehaviorTrace\Criteria\BehaviorTraceAdminQueryRequestDTO;
use Maatify\EventLogging\BehaviorTrace\Criteria\BehaviorTraceCursorDTO;
use Maatify\EventLogging\BehaviorTrace\Criteria\BehaviorTraceQueryDTO;
use Maatify\EventLogging\BehaviorTrace\Exception\BehaviorTraceStorageException;
use Maatify\EventLogging\BehaviorTrace\Factory\BehaviorTraceFactory;
use Maatify\EventLogging\BehaviorTrace\Service\BehaviorTraceReader;
use Maatify\EventLogging\Common\Enum\TrendIntervalEnum;
use Maatify\EventLogging\Common\Repository\Mysql\EventTables;
use Maatify\EventLogging\Tests\Integration\Support\MysqlTestDatabase;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A reader that includes the archive must answer as if no event had been moved.
 *
 * @phpstan-type Filters array{actorType?: string, actorId?: string, action?: string, entityType?: string, entityId?: string, requestId?: string, correlationId?: string}
 */
#[CoversClass(EventTables::class)]
final class BehaviorTraceArchiveReadTest extends TestCase
{
    private const string EVENTS = 'maa_event_logging_behavior_trace';
    private const string ARCHIVE = 'maa_event_logging_behavior_trace_archive';

    private PDO $pdo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo = MysqlTestDatabase::connect();
        MysqlTestDatabase::dropTables($this->pdo);
        foreach ([self::EVENTS, self::ARCHIVE] as $table) {
            $this->pdo->exec((string) file_get_contents(__DIR__ . "/../../../schema/schema.$table.sql"));
        }

        // Several events share a time, and the archived ones lie between the others. Each event has a twin that differs only
        // in its IDs, and one of the two is archived.
        for ($id = 1; $id <= 60; ++$id) {
            $i = $id % 30;
            $this->pdo->prepare('INSERT INTO ' . self::EVENTS . ' (id, event_id, actor_type, actor_id, action, entity_type, entity_id,'
                . ' request_id, correlation_id, metadata, occurred_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute([
                    $id, "event-$id", $i % 2 === 0 ? 'user' : 'admin', $i % 7 === 0 ? null : $i % 3, 'action' . $i % 4, $i % 5 === 0 ? null : 'type' . $i % 5,
                    $i % 5 === 0 ? null : $i % 3, 'req' . $i % 6, 'corr' . $i % 5, "{\"i\": $i}", sprintf('2025-01-%02d 10:00:00', 1 + $i % 10),
                ]);
        }
    }

    protected function tearDown(): void
    {
        if (isset($this->pdo)) {
            MysqlTestDatabase::dropTables($this->pdo);
        }
        parent::tearDown();
    }

    /** @param Filters $filters */
    #[DataProvider('filters')]
    public function testAPageIsTheSameAsBeforeArchiving(array $filters): void
    {
        $requests = [];
        foreach ([null, 'ASC', ' asc ', 'desc', 'bad'] as $direction) {
            foreach ([[null, null], [1, 5], ['2', '7'], ["\0 3", " 9\n"], [1, "\0 50"], [2, 21], ['+02', 1], [-1, -1], ['x', 'x'], [999, 5], [PHP_INT_MAX, 200], [str_repeat('9', 30), 999]] as [$page, $perPage]) {
                $requests[] = new BehaviorTraceAdminQueryRequestDTO(...$filters, page: $page, perPage: $perPage, sortDirection: $direction);
            }
        }
        $read = static fn(BehaviorTraceReader $reader): array => array_map($reader->paginate(...), $requests);

        $this->assertTheArchiveChangesNothing($read);
    }

    /** @param Filters $filters */
    #[DataProvider('filters')]
    public function testCursorReadsAreTheSameAsBeforeArchiving(array $filters): void
    {
        $this->assertTheArchiveChangesNothing(static function (BehaviorTraceReader $reader) use ($filters): array {
            $found = [];
            $last = null;
            do {
                $events = $reader->find(new BehaviorTraceQueryDTO(...$filters, cursorOccurredAt: $last?->occurredAt, cursorId: $last?->id, limit: 7));
                array_push($found, ...$events);
                $last = $events === [] ? null : $events[count($events) - 1];
            } while ($last !== null);

            return $found;
        });
    }

    /** @param Filters $filters */
    #[DataProvider('filters')]
    public function testReportsAreTheSameAsBeforeArchiving(array $filters): void
    {
        $request = new BehaviorTraceAdminQueryRequestDTO(...$filters, after: new DateTimeImmutable('2025-01-02T10:00Z'), before: new DateTimeImmutable('2025-01-09T10:00Z'));

        $this->assertTheArchiveChangesNothing(static fn(BehaviorTraceReader $reader): array => [
            $reader->summarize($request),
            $reader->summarize($request, 2),
            ...$reader->trend($request, TrendIntervalEnum::DAY, new DateTimeZone('Africa/Cairo')),
        ]);
    }

    /** @return iterable<string, array{Filters}> */
    public static function filters(): iterable
    {
        yield 'none' => [[]];
        yield 'actor' => [['actorType' => 'admin', 'actorId' => '1']];
        yield 'action' => [['action' => 'action1']];
        yield 'entity' => [['entityType' => 'type1', 'entityId' => '1']];
        yield 'request and correlation' => [['requestId' => 'req1', 'correlationId' => 'corr1']];
    }

    public function testDatesFilterBothTables(): void
    {
        $dates = ['after' => new DateTimeImmutable('2025-01-03T10:00Z'), 'before' => new DateTimeImmutable('2025-01-06T10:00Z')];

        $this->assertTheArchiveChangesNothing(static fn(BehaviorTraceReader $reader): array => [
            $reader->paginate(new BehaviorTraceAdminQueryRequestDTO(...$dates, perPage: 5)),
            ...$reader->find(new BehaviorTraceQueryDTO(...$dates)),
        ]);
    }

    public function testReadingForwardIsTheSameAsBeforeArchiving(): void
    {
        $this->assertTheArchiveChangesNothing(static function (BehaviorTraceReader $reader): array {
            $found = [];
            $cursor = null;
            do {
                $events = [...$reader->read($cursor, 7)];
                array_push($found, ...$events);
                $last = $events === [] ? null : $events[count($events) - 1];
                $cursor = $last === null ? null : new BehaviorTraceCursorDTO($last->occurredAt, $last->id);
            } while ($cursor !== null);
            self::assertCount(60, $found);

            return $found;
        });
    }

    public function testAReaderDoesNotIncludeTheArchiveByDefault(): void
    {
        $this->archive();
        $request = new BehaviorTraceAdminQueryRequestDTO(after: new DateTimeImmutable('2025-01-01T00:00Z'), before: new DateTimeImmutable('2025-02-01T00:00Z'));
        $counts = static fn(BehaviorTraceReader $reader): array => [
            $reader->paginate($request)->total,
            $reader->paginate($request)->filtered,
            count($reader->find(new BehaviorTraceQueryDTO(limit: 100))),
            count([...$reader->read()]),
            $reader->summarize($request)->events,
        ];

        $this->assertSame([30, 30, 30, 30, 30], $counts(BehaviorTraceFactory::createReader($this->pdo)));
        $this->assertSame([60, 60, 60, 60, 60], $counts(BehaviorTraceFactory::createReader($this->pdo, includeArchive: true)));

        $this->pdo->exec('DROP TABLE ' . self::ARCHIVE);
        $this->assertSame([30, 30, 30, 30, 30], $counts(BehaviorTraceFactory::createReader($this->pdo)));
        $this->expectException(BehaviorTraceStorageException::class);
        $counts(BehaviorTraceFactory::createReader($this->pdo, includeArchive: true));
    }

    /** @param callable(BehaviorTraceReader): array<mixed> $read */
    private function assertTheArchiveChangesNothing(callable $read): void
    {
        $expected = $read(BehaviorTraceFactory::createReader($this->pdo));
        $this->assertNotEmpty($expected);
        $this->archive();

        foreach ([[], [PDO::ATTR_EMULATE_PREPARES => true], [PDO::ATTR_STRINGIFY_FETCHES => true]] as $options) {
            $this->assertEquals($expected, $read(BehaviorTraceFactory::createReader(MysqlTestDatabase::connect($options), includeArchive: true)));
        }
    }

    /** Moves half of the events, from every part of the range. */
    private function archive(): void
    {
        $this->pdo->exec('INSERT INTO ' . self::ARCHIVE . ' SELECT * FROM ' . self::EVENTS . ' WHERE id % 4 IN (1, 2)');
        $this->pdo->exec('DELETE FROM ' . self::EVENTS . ' WHERE id % 4 IN (1, 2)');
    }
}
