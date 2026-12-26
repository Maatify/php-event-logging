<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Integration\AuditTrail;

use DateTimeImmutable;
use DateTimeZone;
use Maatify\EventLogging\AuditTrail\Criteria\AuditTrailAdminQueryRequestDTO;
use Maatify\EventLogging\AuditTrail\Criteria\AuditTrailCursorDTO;
use Maatify\EventLogging\AuditTrail\Criteria\AuditTrailQueryDTO;
use Maatify\EventLogging\AuditTrail\Exception\AuditTrailStorageException;
use Maatify\EventLogging\AuditTrail\Factory\AuditTrailFactory;
use Maatify\EventLogging\AuditTrail\Service\AuditTrailReader;
use Maatify\EventLogging\Common\Enum\TrendIntervalEnum;
use Maatify\EventLogging\Common\Repository\Mysql\EventTables;
use Maatify\EventLogging\Tests\Integration\Support\MysqlTestDatabase;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** A reader that includes the archive must answer as if no event had been moved. */
#[CoversClass(EventTables::class)]
final class AuditTrailArchiveReadTest extends TestCase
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

        // Several events share a time, and the archived ones lie between the others. Each event has a twin that differs only
        // in its IDs, and one of the two is archived.
        for ($id = 1; $id <= 60; ++$id) {
            $i = $id % 30;
            $this->pdo->prepare('INSERT INTO ' . self::EVENTS . ' (id, event_id, actor_type, actor_id, event_key, entity_type, entity_id, subject_type,'
                . ' subject_id, request_id, correlation_id, metadata, occurred_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute([
                    $id, "event-$id", $i % 2 === 0 ? 'user' : 'admin', $i % 7 === 0 ? null : $i % 3, 'key' . $i % 4, 'type' . $i % 5, $i % 3, 'subject' . $i % 2,
                    $i % 4, 'req' . $i % 6, 'corr' . $i % 5, "{\"i\": $i}", sprintf('2025-01-%02d 10:00:00', 1 + $i % 10),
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

    /** @param array<string, string> $filters */
    #[DataProvider('filters')]
    public function testAPageIsTheSameAsBeforeArchiving(array $filters): void
    {
        $requests = [];
        foreach ([null, 'ASC', ' asc ', 'desc', 'bad'] as $direction) {
            foreach ([[null, null], [1, 5], ['2', '7'], ["\0 3", " 9\n"], [1, "\0 50"], [2, 21], ['+02', 1], [-1, -1], ['x', 'x'], [999, 5], [PHP_INT_MAX, 200], [str_repeat('9', 30), 999]] as [$page, $perPage]) {
                $requests[] = new AuditTrailAdminQueryRequestDTO(...$filters, page: $page, perPage: $perPage, sortDirection: $direction);
            }
        }
        $read = static fn(AuditTrailReader $reader): array => array_map($reader->paginate(...), $requests);

        $this->assertTheArchiveChangesNothing($read);
    }

    /** @param array<string, string> $filters */
    #[DataProvider('filters')]
    public function testCursorReadsAreTheSameAsBeforeArchiving(array $filters): void
    {
        $this->assertTheArchiveChangesNothing(static function (AuditTrailReader $reader) use ($filters): array {
            $found = [];
            $last = null;
            do {
                $events = $reader->find(new AuditTrailQueryDTO(...$filters, cursorOccurredAt: $last?->occurredAt, cursorId: $last?->id, limit: 7));
                array_push($found, ...$events);
                $last = $events === [] ? null : $events[count($events) - 1];
            } while ($last !== null);

            return $found;
        });
    }

    /** @param array<string, string> $filters */
    #[DataProvider('filters')]
    public function testReportsAreTheSameAsBeforeArchiving(array $filters): void
    {
        $request = new AuditTrailAdminQueryRequestDTO(...$filters, after: new DateTimeImmutable('2025-01-02T10:00Z'), before: new DateTimeImmutable('2025-01-09T10:00Z'));

        $this->assertTheArchiveChangesNothing(static fn(AuditTrailReader $reader): array => [
            $reader->summarize($request),
            $reader->summarize($request, 2),
            ...$reader->trend($request, TrendIntervalEnum::DAY, new DateTimeZone('Africa/Cairo')),
        ]);
    }

    /** @return iterable<string, array{array<string, string>}> */
    public static function filters(): iterable
    {
        yield 'none' => [[]];
        yield 'actor' => [['actorType' => 'admin', 'actorId' => '1']];
        yield 'eventKey' => [['eventKey' => 'key1']];
        yield 'entity' => [['entityType' => 'type1', 'entityId' => '1']];
        yield 'subject' => [['subjectType' => 'subject1', 'subjectId' => '1']];
        yield 'request and correlation' => [['requestId' => 'req1', 'correlationId' => 'corr1']];
    }

    public function testDatesFilterBothTables(): void
    {
        $dates = ['after' => new DateTimeImmutable('2025-01-03T10:00Z'), 'before' => new DateTimeImmutable('2025-01-06T10:00Z')];

        $this->assertTheArchiveChangesNothing(static fn(AuditTrailReader $reader): array => [
            $reader->paginate(new AuditTrailAdminQueryRequestDTO(...$dates, perPage: 5)),
            ...$reader->find(new AuditTrailQueryDTO(...$dates)),
        ]);
    }

    public function testReadingForwardIsTheSameAsBeforeArchiving(): void
    {
        $this->assertTheArchiveChangesNothing(static function (AuditTrailReader $reader): array {
            $found = [];
            $cursor = null;
            do {
                $events = [...$reader->read($cursor, 7)];
                array_push($found, ...$events);
                $last = $events === [] ? null : $events[count($events) - 1];
                $cursor = $last === null ? null : new AuditTrailCursorDTO($last->occurredAt, $last->id);
            } while ($cursor !== null);
            self::assertCount(60, $found);

            return $found;
        });
    }

    public function testAReaderDoesNotIncludeTheArchiveByDefault(): void
    {
        $this->archive();
        $request = new AuditTrailAdminQueryRequestDTO(after: new DateTimeImmutable('2025-01-01T00:00Z'), before: new DateTimeImmutable('2025-02-01T00:00Z'));
        $counts = static fn(AuditTrailReader $reader): array => [
            $reader->paginate($request)->total,
            $reader->paginate($request)->filtered,
            count($reader->find(new AuditTrailQueryDTO(limit: 100))),
            count([...$reader->read()]),
            $reader->summarize($request)->events,
        ];

        $this->assertSame([30, 30, 30, 30, 30], $counts(AuditTrailFactory::createReader($this->pdo)));
        $this->assertSame([60, 60, 60, 60, 60], $counts(AuditTrailFactory::createReader($this->pdo, includeArchive: true)));

        $this->pdo->exec('DROP TABLE ' . self::ARCHIVE);
        $this->assertSame([30, 30, 30, 30, 30], $counts(AuditTrailFactory::createReader($this->pdo)));
        $this->expectException(AuditTrailStorageException::class);
        $counts(AuditTrailFactory::createReader($this->pdo, includeArchive: true));
    }

    /** @param callable(AuditTrailReader): array<mixed> $read */
    private function assertTheArchiveChangesNothing(callable $read): void
    {
        $expected = $read(AuditTrailFactory::createReader($this->pdo));
        $this->assertNotEmpty($expected);
        $this->archive();

        foreach ([[], [PDO::ATTR_EMULATE_PREPARES => true], [PDO::ATTR_STRINGIFY_FETCHES => true]] as $options) {
            $this->assertEquals($expected, $read(AuditTrailFactory::createReader(MysqlTestDatabase::connect($options), includeArchive: true)));
        }
    }

    /** Moves half of the events, from every part of the range. */
    private function archive(): void
    {
        $this->pdo->exec('INSERT INTO ' . self::ARCHIVE . ' SELECT * FROM ' . self::EVENTS . ' WHERE id % 4 IN (1, 2)');
        $this->pdo->exec('DELETE FROM ' . self::EVENTS . ' WHERE id % 4 IN (1, 2)');
    }
}
