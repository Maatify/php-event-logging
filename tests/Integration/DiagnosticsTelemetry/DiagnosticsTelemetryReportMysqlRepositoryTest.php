<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Integration\DiagnosticsTelemetry;

use DateTimeImmutable;
use DateTimeZone;
use Maatify\EventLogging\DiagnosticsTelemetry\Criteria\DiagnosticsTelemetryAdminQueryRequestDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\DTO\DiagnosticsTelemetryEventKeyCountDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\DTO\DiagnosticsTelemetrySummaryDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\Repository\Mysql\DiagnosticsTelemetryAdminQueryMysqlRepository;
use Maatify\EventLogging\DiagnosticsTelemetry\Repository\Mysql\DiagnosticsTelemetryReportMysqlRepository;
use Maatify\EventLogging\Common\DTO\TrendPointDTO;
use Maatify\EventLogging\Common\DTO\ValueCountDTO;
use Maatify\EventLogging\Common\Enum\TrendIntervalEnum;
use Maatify\EventLogging\Tests\Integration\Support\MysqlTestDatabase;
use PDO;
use Pdo\Mysql;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Checks the numbers of the diagnostics telemetry reports on a real server. */
final class DiagnosticsTelemetryReportMysqlRepositoryTest extends TestCase
{
    private PDO $pdo;
    private DiagnosticsTelemetryReportMysqlRepository $reports;
    private int $inserted = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo = MysqlTestDatabase::connect();
        MysqlTestDatabase::dropTables($this->pdo);
        $this->pdo->exec((string) file_get_contents(__DIR__ . '/../../../schema/schema.maa_event_logging_diagnostics_telemetry.sql'));
        $this->reports = new DiagnosticsTelemetryReportMysqlRepository($this->pdo);
    }

    protected function tearDown(): void
    {
        if (isset($this->pdo)) {
            MysqlTestDatabase::dropTables($this->pdo);
        }
        parent::tearDown();
    }

    public function testASummaryCountsTheEventsOfTheRangeAndSortsEqualCountsByValue(): void
    {
        // An index would return the groups in order and hide a missing order.
        $this->pdo->exec('ALTER TABLE maa_event_logging_diagnostics_telemetry DROP INDEX idx_diag_telemetry_actor_time, DROP INDEX idx_diag_telemetry_event_time, DROP INDEX idx_diag_telemetry_severity_time, DROP INDEX idx_diag_telemetry_route_time');
        // Both ends of the range count. One microsecond outside does not.
        $this->insert('2024-12-31 23:59:59.999999', ['event_key' => 'http.request', 'duration_ms' => 9000]);
        $this->insert('2025-01-01 00:00:00.000000', ['event_key' => 'http.request', 'severity' => 'WARNING', 'actor_id' => 'b', 'route_name' => 'route.2', 'duration_ms' => 10]);
        $this->insert('2025-01-01 12:00:00.000000', ['event_key' => 'db.query', 'severity' => 'ERROR', 'actor_id' => 'a', 'route_name' => 'route.2']);
        $this->insert('2025-01-01 13:00:00.000000', ['event_key' => 'cache.miss', 'severity' => 'WARNING', 'actor_id' => 'c', 'route_name' => 'route.1']);
        $this->insert('2025-01-02 00:00:00.000000', ['event_key' => 'http.request', 'severity' => 'CRITICAL', 'actor_id' => 'c', 'route_name' => 'route.1', 'duration_ms' => 30]);
        $this->insert('2025-01-02 00:00:00.000001', ['event_key' => 'http.request', 'duration_ms' => 9000]);

        $this->assertEquals(new DiagnosticsTelemetrySummaryDTO(
            events: 4,
            actors: 3,
            topEventKeys: [new DiagnosticsTelemetryEventKeyCountDTO('http.request', 2, 20, 30), new DiagnosticsTelemetryEventKeyCountDTO('cache.miss', 1, null, null), new DiagnosticsTelemetryEventKeyCountDTO('db.query', 1, null, null)],
            topSeverities: [new ValueCountDTO('WARNING', 2), new ValueCountDTO('CRITICAL', 1), new ValueCountDTO('ERROR', 1)],
            topRouteNames: [new ValueCountDTO('route.1', 2), new ValueCountDTO('route.2', 2)],
        ), $this->reports->summarize(self::request()));

        $this->assertEquals(new DiagnosticsTelemetrySummaryDTO(
            events: 4,
            actors: 3,
            topEventKeys: [new DiagnosticsTelemetryEventKeyCountDTO('http.request', 2, 20, 30)],
            topSeverities: [new ValueCountDTO('WARNING', 2)],
            topRouteNames: [new ValueCountDTO('route.1', 2)],
        ), $this->reports->summarize(self::request(), 1));
    }

    public function testAListHasTenEntriesByDefaultAndAtMostAHundred(): void
    {
        for ($i = 0; $i < 101; ++$i) {
            $this->insert('2025-01-01 10:00:00', ['event_key' => "key$i", 'severity' => "level$i", 'actor_id' => $i + 1, 'route_name' => "route.$i"]);
        }

        foreach ([[$this->reports->summarize(self::request()), 10], [$this->reports->summarize(self::request(), 100), 100]] as [$summary, $length]) {
            $this->assertSame([101, 101], [$summary->events, $summary->actors]);
            $this->assertSame([$length, $length, $length], [count($summary->topEventKeys), count($summary->topSeverities), count($summary->topRouteNames)]);
        }
    }

    public function testASummaryWithoutEventsIsEmpty(): void
    {
        $this->assertEquals(new DiagnosticsTelemetrySummaryDTO(0, 0, [], [], []), $this->reports->summarize(self::request()));
    }

    public function testActorsDifferByTypeAndIdAndAreCountedWithoutAnId(): void
    {
        foreach ([['user', '7'], ['user', '7'], ['admin', '7'], ['user', 'x'], ['user', 'X'], ['system', null], ['system', null], ['system', null], ['job', null]] as [$type, $id]) {
            $this->insert('2025-01-01 10:00:00', ['actor_type' => $type, 'actor_id' => $id]);
        }

        $summary = $this->reports->summarize(self::request());

        $this->assertSame(6, $summary->actors);
    }

    /** @param list<int|null> $durations */
    #[DataProvider('durations')]
    public function testTheDurationsOfAnEventKeyLeaveOutEventsWithoutOne(array $durations, ?int $average, ?int $longest): void
    {
        foreach ($durations as $duration) {
            $this->insert('2025-01-01 10:00:00', ['duration_ms' => $duration]);
        }
        $this->insert('2025-01-01 10:00:00', ['event_key' => 'other', 'duration_ms' => 77]);

        // The setting is the number of decimals that MySQL adds in AVG() and a division.
        foreach ([[], [PDO::ATTR_EMULATE_PREPARES => true], [PDO::ATTR_STRINGIFY_FETCHES => true], [Mysql::ATTR_INIT_COMMAND => 'SET SESSION div_precision_increment = 0']] as $options) {
            $keys = (new DiagnosticsTelemetryReportMysqlRepository(MysqlTestDatabase::connect($options)))->summarize(self::request())->topEventKeys;

            $this->assertEquals([new DiagnosticsTelemetryEventKeyCountDTO('http.request', count($durations), $average, $longest), new DiagnosticsTelemetryEventKeyCountDTO('other', 1, 77, 77)], $keys);
            $this->assertSame([$average, $longest], [$keys[0]->averageDurationMs, $keys[0]->longestDurationMs]);
        }
    }

    /** @return iterable<string, array{list<int|null>, int|null, int|null}> */
    public static function durations(): iterable
    {
        yield 'no duration' => [[null, null], null, null];
        yield 'some without a duration' => [[10, null, 30], 20, 30];
        yield 'zero is a duration' => [[0, 0], 0, 0];
        yield 'a half is rounded up' => [[1, 2], 2, 2];
        yield 'less than a half is rounded down' => [[1, 1, 2], 1, 2];
        yield 'the longest that the table holds' => [[4294967295, 4294967295], 4294967295, 4294967295];
    }

    public function testEventsWithoutARouteNameAreCountedUnderNull(): void
    {
        foreach (['route.2', null, null, 'route.1'] as $route) {
            $this->insert('2025-01-01 10:00:00', ['route_name' => $route]);
        }
        $this->assertEquals(
            [new ValueCountDTO(null, 2), new ValueCountDTO('route.1', 1), new ValueCountDTO('route.2', 1)],
            $this->reports->summarize(self::request())->topRouteNames,
        );

        $this->insert('2025-01-01 10:00:00', ['route_name' => 'route.2']);
        $this->assertEquals(
            [new ValueCountDTO(null, 2), new ValueCountDTO('route.2', 2), new ValueCountDTO('route.1', 1)],
            $this->reports->summarize(self::request())->topRouteNames,
        );
    }

    public function testValuesThatDifferOnlyInLetterCaseAreCountedTogether(): void
    {
        foreach (['Fe80::A', 'fe80::a', 'FE80::A'] as $spelling) {
            $this->insert('2025-01-01 10:00:00', ['event_key' => $spelling, 'severity' => $spelling, 'duration_ms' => 5, 'actor_type' => $spelling, 'route_name' => $spelling]);
        }

        $summary = $this->reports->summarize(self::request());

        $this->assertSame(1, $summary->actors);
        foreach ([$summary->topEventKeys, $summary->topSeverities, $summary->topRouteNames] as $list) {
            $this->assertSame([3], array_map(static fn(ValueCountDTO|DiagnosticsTelemetryEventKeyCountDTO $count): int => $count->events, $list));
        }
    }

    public function testIntegerIdsOfATableThatTheHostHasNotAlteredAreCounted(): void
    {
        $this->pdo->exec('ALTER TABLE maa_event_logging_diagnostics_telemetry MODIFY actor_id BIGINT NULL');
        $this->insert('2025-01-01 10:00:00', ['actor_id' => 7]);
        $this->insert('2025-01-01 10:00:00', ['actor_id' => 0]);
        $this->insert('2025-01-01 10:00:00', ['actor_id' => null]);

        $this->assertSame(3, $this->reports->summarize(self::request())->actors);
    }

    /** @param array<string, string> $filters */
    #[DataProvider('filters')]
    public function testTheReportsCountTheEventsThatAPageWithTheSameFiltersFinds(array $filters): void
    {
        $values = [
            'actorType' => 'admin', 'actorId' => '9', 'eventKey' => 'cache.miss', 'severity' => 'ERROR',
            'requestId' => 'req-2', 'correlationId' => 'corr-2',
        ];
        $row = [];
        foreach ($values as $field => $value) {
            $row[strtolower((string) preg_replace('/[A-Z]/', '_$0', $field))] = $value;
        }
        // One event has every value, and each of the others differs in one of them.
        $this->insert('2025-01-01 10:00:00', $row);
        foreach (array_keys($row) as $column) {
            $this->insert('2025-01-01 11:00:00', [$column => 'other'] + $row);
        }

        $request = new DiagnosticsTelemetryAdminQueryRequestDTO(...$filters, after: self::request()->after, before: self::request()->before, page: 5, perPage: 1, sortDirection: 'ASC');
        $found = (new DiagnosticsTelemetryAdminQueryMysqlRepository($this->pdo))->paginate($request)->filtered;

        $this->assertSame(7 - count($filters), $found);
        $summary = $this->reports->summarize($request);
        $this->assertSame($found, $summary->events);
        $this->assertSame($found, array_sum(array_map(static fn(DiagnosticsTelemetryEventKeyCountDTO $count): int => $count->events, $summary->topEventKeys)));
        $this->assertSame($found, array_sum(array_map(static fn(ValueCountDTO $count): int => $count->events, $summary->topSeverities)));
        $this->assertSame($found, array_sum(array_map(static fn(ValueCountDTO $count): int => $count->events, $summary->topRouteNames)));
        $this->assertSame([$found, 0], self::events($this->reports->trend($request, TrendIntervalEnum::DAY, new DateTimeZone('UTC'))));
    }

    /** @return iterable<string, array{array<string, string>}> */
    public static function filters(): iterable
    {
        yield 'none' => [[]];
        yield 'actorType' => [['actorType' => 'admin']];
        yield 'actor' => [['actorType' => 'admin', 'actorId' => '9']];
        yield 'actorId' => [['actorId' => '9']];
        yield 'eventKey' => [['eventKey' => 'cache.miss']];
        yield 'severity' => [['severity' => 'ERROR']];
        yield 'requestId' => [['requestId' => 'req-2']];
        yield 'correlationId' => [['correlationId' => 'corr-2']];
    }

    #[DataProvider('intervals')]
    public function testATrendCountsEachEventInThePeriodThatPhpFinds(TrendIntervalEnum $interval, string $after, string $before, string $step): void
    {
        $zone = new DateTimeZone('Africa/Cairo');
        $last = new DateTimeImmutable($before);
        $times = [];
        for ($time = new DateTimeImmutable($after); $time <= $last; $time = $time->modify($step)) {
            $times[] = $time;
            $this->insert($time->format('Y-m-d H:i:s.u'));
        }
        // A server that converted the stored UTC time to its own time zone would find other periods.
        $this->pdo->exec("SET time_zone = '-07:00'");

        $points = $this->reports->trend(new DiagnosticsTelemetryAdminQueryRequestDTO(after: $times[0], before: $last), $interval, $zone);

        $expected = array_fill(0, count($points), 0);
        foreach ($times as $time) {
            $position = 0;
            while (isset($points[$position + 1]) && $points[$position + 1]->start <= $time) {
                ++$position;
            }
            ++$expected[$position];
        }
        $this->assertGreaterThan(2, count($points));
        $this->assertSame($expected, self::events($points));
    }

    /** @return iterable<string, array{TrendIntervalEnum, string, string, string}> */
    public static function intervals(): iterable
    {
        // The clock in Cairo changes at the end of 24 April and of 30 October 2025.
        yield 'hours' => [TrendIntervalEnum::HOUR, '2025-04-24T18:10Z', '2025-04-25T03:00Z', '+7 minutes'];
        yield 'days, clock moves forward' => [TrendIntervalEnum::DAY, '2025-04-22T10:00Z', '2025-04-28T10:00Z', '+59 minutes'];
        yield 'days, clock moves back' => [TrendIntervalEnum::DAY, '2025-10-28T10:00Z', '2025-11-02T10:00Z', '+59 minutes'];
        yield 'weeks' => [TrendIntervalEnum::WEEK, '2025-04-10T10:00Z', '2025-05-10T10:00Z', '+7 hours'];
        yield 'months' => [TrendIntervalEnum::MONTH, '2025-01-15T10:00Z', '2025-12-15T10:00Z', '+61 hours'];
    }

    /** @param array<int, mixed> $options */
    #[DataProvider('connections')]
    public function testAPeriodContainsItsFirstMicrosecondAndNotThatOfTheNextOne(array $options): void
    {
        $this->insert('2025-01-01 21:59:59.999999');
        $this->insert('2025-01-01 22:00:00.000000');
        $this->insert('2025-01-02 21:59:59.999999');

        $points = (new DiagnosticsTelemetryReportMysqlRepository(MysqlTestDatabase::connect($options)))->trend(new DiagnosticsTelemetryAdminQueryRequestDTO(
            after: new DateTimeImmutable('2025-01-01T00:00Z'),
            before: new DateTimeImmutable('2025-01-03T00:00Z'),
        ), TrendIntervalEnum::DAY, new DateTimeZone('Africa/Cairo'));

        $this->assertSame([1, 2, 0], self::events($points));
        $this->assertSame('2025-01-02T00:00:00+02:00', $points[1]->start->format(DATE_ATOM));
    }

    /** @return iterable<string, array{array<int, mixed>}> */
    public static function connections(): iterable
    {
        yield 'native statements' => [[]];
        yield 'emulated statements' => [[PDO::ATTR_EMULATE_PREPARES => true]];
        yield 'numbers as text' => [[PDO::ATTR_STRINGIFY_FETCHES => true]];
        yield 'silent errors' => [[PDO::ATTR_ERRMODE => PDO::ERRMODE_SILENT]];
    }

    public function testATrendCanHaveAThousandPeriods(): void
    {
        $this->insert('2025-01-01 00:00:00');
        $this->insert('2027-09-27 23:59:59.999999');

        $events = self::events($this->reports->trend(new DiagnosticsTelemetryAdminQueryRequestDTO(
            after: new DateTimeImmutable('2025-01-01T00:00Z'),
            before: new DateTimeImmutable('2027-09-27T23:59:59.999999Z'),
        ), TrendIntervalEnum::DAY, new DateTimeZone('UTC')));

        $this->assertCount(1000, $events);
        $this->assertSame([0 => 1, 999 => 1], array_filter($events));
    }

    #[DataProvider('farDates')]
    public function testATrendWorksForEveryDateThatTheTableHolds(string $first, string $last, int $periods): void
    {
        $this->insert(str_replace('T', ' ', $first));
        $this->insert(str_replace('T', ' ', $last));

        $events = self::events($this->reports->trend(new DiagnosticsTelemetryAdminQueryRequestDTO(
            after: new DateTimeImmutable($first . 'Z'),
            before: new DateTimeImmutable($last . 'Z'),
        ), TrendIntervalEnum::DAY, new DateTimeZone('UTC')));

        $this->assertSame([1, ...array_fill(0, $periods - 2, 0), 1], $events);
    }

    /** @return iterable<string, array{string, string, int}> */
    public static function farDates(): iterable
    {
        yield 'before 1970' => ['1969-12-30T23:59:59.999999', '1970-01-01T00:00:00.000000', 3];
        yield 'the last day' => ['9999-12-29T23:59:59.999999', '9999-12-31T23:59:59.999999', 3];
        yield 'the year 0 from March' => ['0000-03-01T00:00:00.000000', '0000-03-03T00:00:00.000000', 3];
    }

    public function testReportsInATransactionOfTheHostUseItsSnapshotAndLeaveItOpen(): void
    {
        $this->insert('2025-01-01 10:00:00');
        $this->pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $this->pdo->beginTransaction();
        $this->assertSame(1, $this->reports->summarize(self::request())->events);

        $this->insert('2025-01-01 10:00:00', [], MysqlTestDatabase::connect());

        $summary = $this->reports->summarize(self::request());
        $this->assertSame([1, 1], [$summary->events, $summary->topSeverities[0]->events]);
        $this->assertSame([1, 0], self::events($this->reports->trend(self::request(), TrendIntervalEnum::DAY, new DateTimeZone('UTC'))));
        $this->assertTrue($this->pdo->inTransaction());
        $this->pdo->rollBack();
        $this->assertSame(2, $this->reports->summarize(self::request())->events);
    }

    private static function request(): DiagnosticsTelemetryAdminQueryRequestDTO
    {
        return new DiagnosticsTelemetryAdminQueryRequestDTO(after: new DateTimeImmutable('2025-01-01T00:00Z'), before: new DateTimeImmutable('2025-01-02T00:00Z'));
    }

    /**
     * @param list<TrendPointDTO> $points
     *
     * @return list<int>
     */
    private static function events(array $points): array
    {
        return array_map(static fn(TrendPointDTO $point): int => $point->events, $points);
    }

    /** @param array<string, int|string|null> $values Columns that differ from the default event. */
    private function insert(string $occurredAt, array $values = [], ?PDO $pdo = null): void
    {
        $row = $values + ['actor_type' => 'user', 'actor_id' => '1', 'event_key' => 'http.request', 'severity' => 'WARNING'];
        $row += ['event_id' => 'event-' . ++$this->inserted, 'metadata' => '{}', 'occurred_at' => $occurredAt];

        ($pdo ?? $this->pdo)->prepare(sprintf(
            'INSERT INTO maa_event_logging_diagnostics_telemetry (%s) VALUES (:%s)',
            implode(', ', array_keys($row)),
            implode(', :', array_keys($row)),
        ))->execute($row);
    }
}
