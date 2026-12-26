<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Integration\AuthoritativeAudit;

use DateTimeImmutable;
use DateTimeZone;
use Maatify\EventLogging\AuthoritativeAudit\Criteria\AuthoritativeAuditAdminQueryRequestDTO;
use Maatify\EventLogging\AuthoritativeAudit\DTO\AuthoritativeAuditSummaryDTO;
use Maatify\EventLogging\AuthoritativeAudit\Factory\AuthoritativeAuditFactory;
use Maatify\EventLogging\AuthoritativeAudit\Repository\Mysql\AuthoritativeAuditAdminQueryMysqlRepository;
use Maatify\EventLogging\AuthoritativeAudit\Repository\Mysql\AuthoritativeAuditReportMysqlRepository;
use Maatify\EventLogging\Common\DTO\ActorCountDTO;
use Maatify\EventLogging\Common\DTO\TrendPointDTO;
use Maatify\EventLogging\Common\DTO\ValueCountDTO;
use Maatify\EventLogging\Common\Enum\TrendIntervalEnum;
use Maatify\EventLogging\Tests\Integration\Support\MysqlTestDatabase;
use Maatify\EventLogging\Tests\Support\FixedClock;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Checks the numbers of the authoritative audit reports on a real server. */
final class AuthoritativeAuditReportMysqlRepositoryTest extends TestCase
{
    private PDO $pdo;
    private AuthoritativeAuditReportMysqlRepository $reports;
    private int $inserted = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo = MysqlTestDatabase::connect();
        MysqlTestDatabase::dropTables($this->pdo);
        $this->pdo->exec((string) file_get_contents(__DIR__ . '/../../../schema/schema.maa_event_logging_authoritative_audit.sql'));
        $this->reports = new AuthoritativeAuditReportMysqlRepository($this->pdo);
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
        $this->pdo->exec('ALTER TABLE maa_event_logging_authoritative_audit_log DROP INDEX idx_auth_audit_log_actor_time, DROP INDEX idx_auth_audit_log_action_time, DROP INDEX idx_auth_audit_log_target_time');
        // Both ends of the range count. One microsecond outside does not.
        $this->insert('2024-12-31 23:59:59.999999', ['action' => 'outside']);
        $this->insert('2025-01-01 00:00:00.000000', ['action' => 'role.assign', 'risk_level' => 'MEDIUM', 'actor_id' => 'b', 'target_type' => 'user']);
        $this->insert('2025-01-01 12:00:00.000000', ['action' => 'role.remove', 'risk_level' => 'LOW', 'actor_id' => 'a', 'target_type' => 'user']);
        $this->insert('2025-01-01 13:00:00.000000', ['action' => 'role.create', 'risk_level' => 'MEDIUM', 'actor_id' => 'c', 'target_type' => 'role']);
        $this->insert('2025-01-02 00:00:00.000000', ['action' => 'role.assign', 'risk_level' => 'CRITICAL', 'actor_id' => 'c', 'target_type' => 'role']);
        $this->insert('2025-01-02 00:00:00.000001', ['action' => 'outside']);

        $this->assertEquals(new AuthoritativeAuditSummaryDTO(
            events: 4,
            actors: 3,
            topActions: [new ValueCountDTO('role.assign', 2), new ValueCountDTO('role.create', 1), new ValueCountDTO('role.remove', 1)],
            topRiskLevels: [new ValueCountDTO('MEDIUM', 2), new ValueCountDTO('CRITICAL', 1), new ValueCountDTO('LOW', 1)],
            topActors: [new ActorCountDTO('user', 'c', 2), new ActorCountDTO('user', 'a', 1), new ActorCountDTO('user', 'b', 1)],
            topTargetTypes: [new ValueCountDTO('role', 2), new ValueCountDTO('user', 2)],
        ), $this->reports->summarize(self::request()));

        $this->assertEquals(new AuthoritativeAuditSummaryDTO(
            events: 4,
            actors: 3,
            topActions: [new ValueCountDTO('role.assign', 2)],
            topRiskLevels: [new ValueCountDTO('MEDIUM', 2)],
            topActors: [new ActorCountDTO('user', 'c', 2)],
            topTargetTypes: [new ValueCountDTO('role', 2)],
        ), $this->reports->summarize(self::request(), 1));
    }

    public function testAListHasTenEntriesByDefaultAndAtMostAHundred(): void
    {
        for ($i = 0; $i < 101; ++$i) {
            $this->insert('2025-01-01 10:00:00', ['action' => "action$i", 'risk_level' => "level$i", 'actor_id' => $i + 1, 'target_type' => "target$i"]);
        }

        foreach ([[$this->reports->summarize(self::request()), 10], [$this->reports->summarize(self::request(), 100), 100]] as [$summary, $length]) {
            $this->assertSame([101, 101], [$summary->events, $summary->actors]);
            $this->assertSame([$length, $length, $length, $length], [count($summary->topActions), count($summary->topRiskLevels), count($summary->topActors), count($summary->topTargetTypes)]);
        }
    }

    public function testASummaryWithoutEventsIsEmpty(): void
    {
        $this->assertEquals(new AuthoritativeAuditSummaryDTO(0, 0, [], [], [], []), $this->reports->summarize(self::request()));
    }

    public function testActorsDifferByTypeAndIdAndAreCountedWithoutAnId(): void
    {
        foreach ([['user', '7'], ['user', '7'], ['admin', '7'], ['user', 'x'], ['user', 'X'], ['system', null], ['system', null], ['system', null], ['job', null]] as [$type, $id]) {
            $this->insert('2025-01-01 10:00:00', ['actor_type' => $type, 'actor_id' => $id]);
        }

        $summary = $this->reports->summarize(self::request());

        $this->assertSame(6, $summary->actors);
        $this->assertEquals([
            new ActorCountDTO('system', null, 3),
            new ActorCountDTO('user', '7', 2),
            new ActorCountDTO('admin', '7', 1),
            new ActorCountDTO('job', null, 1),
            new ActorCountDTO('user', 'X', 1),
            new ActorCountDTO('user', 'x', 1),
        ], $summary->topActors);
    }

    public function testARecordedEventIsCountedAfterTheWorkerHasCopiedIt(): void
    {
        $clock = new FixedClock(new DateTimeImmutable('2025-01-01T10:00Z'));
        $this->pdo->beginTransaction();
        AuthoritativeAuditFactory::create($this->pdo, $clock)->record('role.assign', 'HIGH', 'ADMIN', 7, 'user', 8, [], 'corr');
        $this->pdo->commit();
        $zone = new DateTimeZone('UTC');

        $this->assertSame(0, $this->reports->summarize(self::request())->events);
        $this->assertSame([0, 0], self::events($this->reports->trend(self::request(), TrendIntervalEnum::DAY, $zone)));

        AuthoritativeAuditFactory::createOutboxWorker($this->pdo, $clock)->run();

        $this->assertEquals(new AuthoritativeAuditSummaryDTO(
            events: 1,
            actors: 1,
            topActions: [new ValueCountDTO('role.assign', 1)],
            topRiskLevels: [new ValueCountDTO('HIGH', 1)],
            topActors: [new ActorCountDTO('ADMIN', '7', 1)],
            topTargetTypes: [new ValueCountDTO('user', 1)],
        ), $this->reports->summarize(self::request()));
        $this->assertSame([1, 0], self::events($this->reports->trend(self::request(), TrendIntervalEnum::DAY, $zone)));
    }

    public function testValuesThatDifferOnlyInLetterCaseAreCountedTogether(): void
    {
        foreach (['Role', 'role', 'ROLE'] as $spelling) {
            $this->insert('2025-01-01 10:00:00', ['action' => $spelling, 'risk_level' => $spelling, 'actor_type' => $spelling, 'target_type' => $spelling]);
        }

        $summary = $this->reports->summarize(self::request());

        $this->assertSame(1, $summary->actors);
        foreach ([$summary->topActions, $summary->topRiskLevels, $summary->topActors, $summary->topTargetTypes] as $list) {
            $this->assertSame([3], array_map(static fn(ValueCountDTO|ActorCountDTO $count): int => $count->events, $list));
        }
    }

    public function testAnIntegerIdOfATableThatTheHostHasNotAlteredIsReturnedAsText(): void
    {
        $this->pdo->exec('ALTER TABLE maa_event_logging_authoritative_audit_log MODIFY actor_id BIGINT NULL');
        $this->insert('2025-01-01 10:00:00', ['actor_id' => 7]);
        $this->insert('2025-01-01 10:00:00', ['actor_id' => 0]);
        $this->insert('2025-01-01 10:00:00', ['actor_id' => null]);

        $summary = $this->reports->summarize(self::request());

        $this->assertSame(3, $summary->actors);
        $this->assertEquals([new ActorCountDTO('user', null, 1), new ActorCountDTO('user', '0', 1), new ActorCountDTO('user', '7', 1)], $summary->topActors);
    }

    /** @param array<string, string> $filters */
    #[DataProvider('filters')]
    public function testTheReportsCountTheEventsThatAPageWithTheSameFiltersFinds(array $filters): void
    {
        $values = [
            'actorType' => 'admin', 'actorId' => '9', 'action' => 'role.create', 'targetType' => 'role', 'targetId' => '8',
            'correlationId' => 'corr-2',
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

        $request = new AuthoritativeAuditAdminQueryRequestDTO(...$filters, after: self::request()->after, before: self::request()->before, page: 5, perPage: 1, sortDirection: 'ASC');
        $found = (new AuthoritativeAuditAdminQueryMysqlRepository($this->pdo))->paginate($request)->filtered;

        $this->assertSame(isset($filters['eventId']) ? 1 : 7 - count($filters), $found);
        $summary = $this->reports->summarize($request);
        $this->assertSame($found, $summary->events);
        $this->assertSame($found, array_sum(array_map(static fn(ValueCountDTO $count): int => $count->events, $summary->topActions)));
        $this->assertSame($found, array_sum(array_map(static fn(ValueCountDTO $count): int => $count->events, $summary->topRiskLevels)));
        $this->assertSame($found, array_sum(array_map(static fn(ActorCountDTO $count): int => $count->events, $summary->topActors)));
        $this->assertSame($found, array_sum(array_map(static fn(ValueCountDTO $count): int => $count->events, $summary->topTargetTypes)));
        $this->assertSame([$found, 0], self::events($this->reports->trend($request, TrendIntervalEnum::DAY, new DateTimeZone('UTC'))));
    }

    /** @return iterable<string, array{array<string, string>}> */
    public static function filters(): iterable
    {
        yield 'none' => [[]];
        yield 'actorType' => [['actorType' => 'admin']];
        yield 'actor' => [['actorType' => 'admin', 'actorId' => '9']];
        yield 'actorId' => [['actorId' => '9']];
        yield 'action' => [['action' => 'role.create']];
        yield 'targetType' => [['targetType' => 'role']];
        yield 'targetId' => [['targetId' => '8']];
        yield 'eventId' => [['eventId' => 'event-1']];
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

        $points = $this->reports->trend(new AuthoritativeAuditAdminQueryRequestDTO(after: $times[0], before: $last), $interval, $zone);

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

        $points = (new AuthoritativeAuditReportMysqlRepository(MysqlTestDatabase::connect($options)))->trend(new AuthoritativeAuditAdminQueryRequestDTO(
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

        $events = self::events($this->reports->trend(new AuthoritativeAuditAdminQueryRequestDTO(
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

        $events = self::events($this->reports->trend(new AuthoritativeAuditAdminQueryRequestDTO(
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
        $this->assertSame([1, 1], [$summary->events, $summary->topActors[0]->events]);
        $this->assertSame([1, 0], self::events($this->reports->trend(self::request(), TrendIntervalEnum::DAY, new DateTimeZone('UTC'))));
        $this->assertTrue($this->pdo->inTransaction());
        $this->pdo->rollBack();
        $this->assertSame(2, $this->reports->summarize(self::request())->events);
    }

    private static function request(): AuthoritativeAuditAdminQueryRequestDTO
    {
        return new AuthoritativeAuditAdminQueryRequestDTO(after: new DateTimeImmutable('2025-01-01T00:00Z'), before: new DateTimeImmutable('2025-01-02T00:00Z'));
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
        $row = $values + ['actor_type' => 'user', 'actor_id' => '1', 'action' => 'role.assign', 'risk_level' => 'MEDIUM', 'target_type' => 'user'];
        $row += ['event_id' => 'event-' . ++$this->inserted, 'occurred_at' => $occurredAt];

        ($pdo ?? $this->pdo)->prepare(sprintf(
            'INSERT INTO maa_event_logging_authoritative_audit_log (%s) VALUES (:%s)',
            implode(', ', array_keys($row)),
            implode(', :', array_keys($row)),
        ))->execute($row);
    }
}
