<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Integration\DeliveryOperations;

use DateTimeImmutable;
use DateTimeZone;
use Maatify\EventLogging\DeliveryOperations\Criteria\DeliveryOperationsAdminQueryRequestDTO;
use Maatify\EventLogging\DeliveryOperations\DTO\DeliveryOperationsChannelStatusCountDTO;
use Maatify\EventLogging\DeliveryOperations\DTO\DeliveryOperationsProviderStatusCountDTO;
use Maatify\EventLogging\DeliveryOperations\DTO\DeliveryOperationsSummaryDTO;
use Maatify\EventLogging\DeliveryOperations\Repository\Mysql\DeliveryOperationsAdminQueryMysqlRepository;
use Maatify\EventLogging\DeliveryOperations\Repository\Mysql\DeliveryOperationsReportMysqlRepository;
use Maatify\EventLogging\Common\DTO\TrendPointDTO;
use Maatify\EventLogging\Common\DTO\ValueCountDTO;
use Maatify\EventLogging\Common\Enum\TrendIntervalEnum;
use Maatify\EventLogging\Tests\Integration\Support\MysqlTestDatabase;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/** Checks the numbers of the delivery operation reports on a real server. */
final class DeliveryOperationsReportMysqlRepositoryTest extends TestCase
{
    private PDO $pdo;
    private DeliveryOperationsReportMysqlRepository $reports;
    private int $inserted = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo = MysqlTestDatabase::connect();
        MysqlTestDatabase::dropTables($this->pdo);
        $this->pdo->exec((string) file_get_contents(__DIR__ . '/../../../schema/schema.maa_event_logging_delivery_operations.sql'));
        $this->reports = new DeliveryOperationsReportMysqlRepository($this->pdo);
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
        $this->pdo->exec('ALTER TABLE maa_event_logging_delivery_operations DROP INDEX idx_delivery_ops_actor_time, DROP INDEX idx_delivery_ops_channel_time, DROP INDEX idx_delivery_ops_status_time');
        // Both ends of the range count. One microsecond outside does not.
        $this->insert('2024-12-31 23:59:59.999999');
        $this->insert('2025-01-01 00:00:00.000000', ['channel' => 'sms', 'provider' => 'p2', 'status' => 'SENT', 'actor_type' => 'user', 'actor_id' => 'b']);
        $this->insert('2025-01-01 12:00:00.000000', ['channel' => 'sms', 'provider' => 'p1', 'status' => 'FAILED', 'error_code' => 'timeout', 'actor_type' => 'user', 'actor_id' => 'a']);
        $this->insert('2025-01-01 13:00:00.000000', ['channel' => 'email', 'provider' => 'p1', 'status' => 'SENT', 'actor_type' => 'user', 'actor_id' => 'a']);
        $this->insert('2025-01-01 14:00:00.000000', ['channel' => 'email', 'provider' => 'p1', 'status' => 'FAILED', 'error_code' => 'refused']);
        $this->insert('2025-01-02 00:00:00.000000', ['channel' => 'sms', 'provider' => 'p2', 'status' => 'SENT']);
        $this->insert('2025-01-02 00:00:00.000001');

        $this->assertEquals(new DeliveryOperationsSummaryDTO(
            events: 5,
            actors: 2,
            topStatuses: [new ValueCountDTO('SENT', 3), new ValueCountDTO('FAILED', 2)],
            topChannelStatuses: [
                new DeliveryOperationsChannelStatusCountDTO('sms', 'SENT', 2),
                new DeliveryOperationsChannelStatusCountDTO('email', 'FAILED', 1),
                new DeliveryOperationsChannelStatusCountDTO('email', 'SENT', 1),
                new DeliveryOperationsChannelStatusCountDTO('sms', 'FAILED', 1),
            ],
            topProviderStatuses: [
                new DeliveryOperationsProviderStatusCountDTO('p1', 'FAILED', 2),
                new DeliveryOperationsProviderStatusCountDTO('p2', 'SENT', 2),
                new DeliveryOperationsProviderStatusCountDTO('p1', 'SENT', 1),
            ],
            topErrorCodes: [new ValueCountDTO(null, 3), new ValueCountDTO('refused', 1), new ValueCountDTO('timeout', 1)],
        ), $this->reports->summarize(self::request()));

        $this->assertEquals(new DeliveryOperationsSummaryDTO(
            events: 5,
            actors: 2,
            topStatuses: [new ValueCountDTO('SENT', 3)],
            topChannelStatuses: [new DeliveryOperationsChannelStatusCountDTO('sms', 'SENT', 2)],
            topProviderStatuses: [new DeliveryOperationsProviderStatusCountDTO('p1', 'FAILED', 2)],
            topErrorCodes: [new ValueCountDTO(null, 3)],
        ), $this->reports->summarize(self::request(), 1));
    }

    public function testEveryEventOfOneMessageIsCounted(): void
    {
        foreach (['QUEUED', 'SENT', 'DELIVERED'] as $status) {
            $this->insert('2025-01-01 10:00:00', ['status' => $status, 'provider_message_id' => 'message-1', 'correlation_id' => 'corr-1']);
        }

        $summary = $this->reports->summarize(self::request());

        $this->assertSame(3, $summary->events);
        $this->assertEquals([new ValueCountDTO('DELIVERED', 1), new ValueCountDTO('QUEUED', 1), new ValueCountDTO('SENT', 1)], $summary->topStatuses);
    }

    public function testAPairIsCountedOnceForAllValuesOfTheOtherFields(): void
    {
        foreach ([['email', 'p1'], ['email', 'p2'], ['sms', 'p1']] as [$channel, $provider]) {
            $this->insert('2025-01-01 10:00:00', ['channel' => $channel, 'provider' => $provider]);
        }

        $summary = $this->reports->summarize(self::request());

        $this->assertEquals([new DeliveryOperationsChannelStatusCountDTO('email', 'SENT', 2), new DeliveryOperationsChannelStatusCountDTO('sms', 'SENT', 1)], $summary->topChannelStatuses);
        $this->assertEquals([new DeliveryOperationsProviderStatusCountDTO('p1', 'SENT', 2), new DeliveryOperationsProviderStatusCountDTO('p2', 'SENT', 1)], $summary->topProviderStatuses);
    }

    public function testAListHasTenEntriesByDefaultAndAtMostAHundred(): void
    {
        for ($i = 0; $i < 101; ++$i) {
            $this->insert('2025-01-01 10:00:00', ['status' => "status$i", 'provider' => "provider$i", 'error_code' => "code$i", 'actor_type' => 'user', 'actor_id' => $i + 1]);
        }

        foreach ([[$this->reports->summarize(self::request()), 10], [$this->reports->summarize(self::request(), 100), 100]] as [$summary, $length]) {
            $this->assertSame([101, 101], [$summary->events, $summary->actors]);
            $this->assertSame([$length, $length, $length, $length], [count($summary->topStatuses), count($summary->topChannelStatuses), count($summary->topProviderStatuses), count($summary->topErrorCodes)]);
        }
    }

    public function testASummaryWithoutEventsIsEmpty(): void
    {
        $this->assertEquals(new DeliveryOperationsSummaryDTO(0, 0, [], [], [], []), $this->reports->summarize(self::request()));
    }

    /** @param list<array{string|null, int|string|null}> $actors */
    #[DataProvider('actors')]
    public function testAnEventWithoutAnActorIsNotCountedAsOne(array $actors, int $expected): void
    {
        foreach ($actors as [$type, $id]) {
            $this->insert('2025-01-01 10:00:00', ['actor_type' => $type, 'actor_id' => $id]);
        }

        $summary = $this->reports->summarize(self::request());

        $this->assertSame([count($actors), $expected], [$summary->events, $summary->actors]);
    }

    /** @return iterable<string, array{list<array{string|null, int|string|null}>, int}> */
    public static function actors(): iterable
    {
        yield 'no actor' => [[[null, null], [null, null]], 0];
        yield 'an actor and no actor' => [[['user', '7'], [null, null]], 1];
        yield 'different types and IDs' => [[['user', '7'], ['user', '7'], ['admin', '7'], ['user', 'x'], ['user', 'X']], 4];
        yield 'types without an ID' => [[['system', null], ['system', null], ['job', null], ['system', '1']], 3];
        yield 'a blank type and no type' => [[[' ', '7'], [null, '7'], [' ', null], [null, null]], 3];
        yield 'IDs without a type' => [[[null, '7'], [null, '7'], [null, '8'], ['user', '7'], [null, null]], 3];
    }

    public function testEventsWithoutAProviderOrErrorCodeAreCountedUnderNull(): void
    {
        foreach (['b' => 'FAILED', '' => 'SENT', 'a' => 'SENT'] as $value => $status) {
            $this->insert('2025-01-01 10:00:00', ['provider' => $value ?: null, 'error_code' => $value ?: null, 'status' => $status]);
        }
        $this->insert('2025-01-01 10:00:00');
        $summary = $this->reports->summarize(self::request());
        $this->assertEquals([
            new DeliveryOperationsProviderStatusCountDTO(null, 'SENT', 2),
            new DeliveryOperationsProviderStatusCountDTO('a', 'SENT', 1),
            new DeliveryOperationsProviderStatusCountDTO('b', 'FAILED', 1),
        ], $summary->topProviderStatuses);
        $this->assertEquals([new ValueCountDTO(null, 2), new ValueCountDTO('a', 1), new ValueCountDTO('b', 1)], $summary->topErrorCodes);

        $this->insert('2025-01-01 10:00:00', ['provider' => 'b', 'error_code' => 'b', 'status' => 'FAILED']);
        $summary = $this->reports->summarize(self::request());
        $this->assertSame([null, 'b', 'a'], array_column($summary->topProviderStatuses, 'provider'));
        $this->assertSame([null, 'b', 'a'], array_column($summary->topErrorCodes, 'value'));
    }

    public function testValuesThatDifferOnlyInLetterCaseAreCountedTogether(): void
    {
        foreach (['View', 'view', 'VIEW'] as $spelling) {
            $this->insert('2025-01-01 10:00:00', ['status' => $spelling, 'channel' => $spelling, 'provider' => $spelling, 'error_code' => $spelling, 'actor_type' => $spelling]);
        }

        $summary = $this->reports->summarize(self::request());

        $this->assertSame(1, $summary->actors);
        foreach ([$summary->topStatuses, $summary->topChannelStatuses, $summary->topProviderStatuses, $summary->topErrorCodes] as $list) {
            $this->assertSame([3], array_column($list, 'events'));
        }
    }

    public function testIntegerIdsOfATableThatTheHostHasNotAlteredAreCounted(): void
    {
        $this->pdo->exec('ALTER TABLE maa_event_logging_delivery_operations MODIFY actor_id BIGINT NULL');
        foreach ([7, 0, null] as $id) {
            $this->insert('2025-01-01 10:00:00', ['actor_type' => 'user', 'actor_id' => $id]);
        }

        $this->assertSame(3, $this->reports->summarize(self::request())->actors);
    }

    /** @param array<string, mixed> $filters */
    #[DataProvider('filters')]
    public function testTheReportsCountTheEventsThatAPageWithTheSameFiltersFinds(array $filters, int $expected): void
    {
        $row = [
            'channel' => 'sms', 'operation_type' => 'job_run', 'actor_type' => 'admin', 'actor_id' => '9', 'target_type' => 'phone', 'target_id' => '5',
            'status' => 'FAILED', 'attempt_no' => 3, 'scheduled_at' => '2025-01-01 08:00:00', 'completed_at' => '2025-01-01 09:00:00',
            'correlation_id' => 'corr-2', 'request_id' => 'req-2', 'provider' => 'p1', 'provider_message_id' => 'message-2',
            'error_code' => 'timeout', 'error_message' => 'took 100% of the time', 'metadata' => '{"batch":{"no":7}}',
        ];
        // One event has every value. Each of the others differs in one of them, first with another value and then without one.
        $this->insert('2025-01-01 10:00:00', $row);
        $others = ['attempt_no' => 9, 'scheduled_at' => '2025-02-01 00:00:00', 'completed_at' => '2025-02-01 00:00:00', 'metadata' => '{"batch":{"no":8}}'];
        foreach (array_keys($row) as $column) {
            $this->insert('2025-01-01 11:00:00', [$column => $others[$column] ?? 'other'] + $row);
        }
        $optional = array_diff(array_keys($row), ['channel', 'operation_type', 'status', 'attempt_no', 'metadata']);
        foreach ($optional as $column) {
            $this->insert('2025-01-01 11:00:00', [$column => null] + $row);
        }
        $this->insert('2025-01-01 11:00:00', ['scheduled_at' => '2024-12-01 00:00:00', 'completed_at' => '2024-12-01 00:00:00', 'attempt_no' => 1] + $row);
        $this->assertSame(31, $this->inserted);

        $request = (new ReflectionClass(DeliveryOperationsAdminQueryRequestDTO::class))->newInstanceArgs($filters + [
            'after' => self::request()->after, 'before' => self::request()->before, 'page' => 5, 'perPage' => 1, 'sortDirection' => 'ASC',
        ]);

        $this->assertSame($expected, (new DeliveryOperationsAdminQueryMysqlRepository($this->pdo))->paginate($request)->filtered);
        $summary = $this->reports->summarize($request);
        $this->assertSame($expected, $summary->events);
        foreach ([$summary->topStatuses, $summary->topChannelStatuses, $summary->topProviderStatuses, $summary->topErrorCodes] as $list) {
            $this->assertSame($expected, array_sum(array_column($list, 'events')));
        }
        $this->assertSame([$expected, 0], self::events($this->reports->trend($request, TrendIntervalEnum::DAY, new DateTimeZone('UTC'))));
    }

    /** @return iterable<string, array{array<string, mixed>, int}> */
    public static function filters(): iterable
    {
        yield 'none' => [[], 31];
        yield 'id' => [['id' => 1], 1];
        yield 'eventId' => [['eventId' => 'event-2'], 1];
        foreach (['channel' => 'sms', 'operationType' => 'job_run', 'status' => 'FAILED'] as $filter => $value) {
            yield $filter => [[$filter => $value], 30];
        }
        $optional = [
            'actorType' => 'admin', 'actorId' => '9', 'targetType' => 'phone', 'targetId' => '5', 'correlationId' => 'corr-2', 'requestId' => 'req-2',
            'provider' => 'p1', 'providerMessageId' => 'message-2', 'errorCode' => 'timeout', 'errorMessageLike' => '100%',
        ];
        foreach ($optional as $filter => $value) {
            yield $filter => [[$filter => $value], 29];
        }
        yield 'attemptNoMin' => [['attemptNoMin' => 3], 30];
        yield 'attemptNoMax' => [['attemptNoMax' => 3], 30];
        foreach (['scheduled' => '2025-01-01T08:00Z', 'completed' => '2025-01-01T09:00Z'] as $date => $time) {
            yield "{$date}After" => [["{$date}After" => new DateTimeImmutable($time)], 29];
            yield "{$date}Before" => [["{$date}Before" => new DateTimeImmutable($time)], 29];
        }
        yield 'metadataFilters' => [['metadataFilters' => ['$.batch.no' => 7]], 30];
        foreach (['actorType', 'actorId', 'targetType', 'targetId', 'scheduledAt', 'completedAt', 'correlationId', 'requestId', 'provider', 'providerMessageId', 'errorCode', 'errorMessage'] as $field) {
            yield "$field is null" => [['nullStateFilters' => [$field => true]], 1];
            yield "$field is not null" => [['nullStateFilters' => [$field => false]], 30];
        }
        yield 'several' => [['channel' => 'sms', 'status' => 'FAILED', 'provider' => 'p1', 'attemptNoMin' => 2], 26];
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

        $points = $this->reports->trend(new DeliveryOperationsAdminQueryRequestDTO(after: $times[0], before: $last), $interval, $zone);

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

        $points = (new DeliveryOperationsReportMysqlRepository(MysqlTestDatabase::connect($options)))->trend(new DeliveryOperationsAdminQueryRequestDTO(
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

        $events = self::events($this->reports->trend(new DeliveryOperationsAdminQueryRequestDTO(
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

        $events = self::events($this->reports->trend(new DeliveryOperationsAdminQueryRequestDTO(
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
        $this->assertSame([1, 1], [$summary->events, $summary->topStatuses[0]->events]);
        $this->assertSame([1, 0], self::events($this->reports->trend(self::request(), TrendIntervalEnum::DAY, new DateTimeZone('UTC'))));
        $this->assertTrue($this->pdo->inTransaction());
        $this->pdo->rollBack();
        $this->assertSame(2, $this->reports->summarize(self::request())->events);
    }

    private static function request(): DeliveryOperationsAdminQueryRequestDTO
    {
        return new DeliveryOperationsAdminQueryRequestDTO(after: new DateTimeImmutable('2025-01-01T00:00Z'), before: new DateTimeImmutable('2025-01-02T00:00Z'));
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
        $row = $values + ['channel' => 'email', 'operation_type' => 'notification_send', 'status' => 'SENT'];
        $row += ['event_id' => 'event-' . ++$this->inserted, 'metadata' => '{}', 'occurred_at' => $occurredAt];

        ($pdo ?? $this->pdo)->prepare(sprintf(
            'INSERT INTO maa_event_logging_delivery_operations (%s) VALUES (:%s)',
            implode(', ', array_keys($row)),
            implode(', :', array_keys($row)),
        ))->execute($row);
    }
}
