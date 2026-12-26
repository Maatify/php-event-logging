<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\Common;

use DateTimeImmutable;
use DateTimeZone;
use Maatify\EventLogging\Common\DTO\TrendPointDTO;
use Maatify\EventLogging\Common\Enum\TrendIntervalEnum;
use Maatify\EventLogging\Common\TrendPeriods;
use Maatify\EventLogging\Exception\RowHydrationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(TrendPeriods::class)]
final class TrendPeriodsTest extends TestCase
{
    /** @param list<string> $starts */
    #[DataProvider('ranges')]
    public function testThePeriodsFollowTheClockAndCalendarOfTheTimeZone(string $zone, TrendIntervalEnum $interval, string $after, string $before, array $starts): void
    {
        $this->assertSame($starts, self::starts($zone, $interval, $after, $before));
    }

    /** @return iterable<string, array{string, TrendIntervalEnum, string, string, list<string>}> */
    public static function ranges(): iterable
    {
        yield 'one instant' => ['UTC', TrendIntervalEnum::DAY, '2025-01-01T00:00Z', '2025-01-01T00:00Z', ['2025-01-01 00:00 +00:00']];
        yield 'a range that ends before the next day' => ['UTC', TrendIntervalEnum::DAY, '2025-01-01T23:59Z', '2025-01-01T23:59:59.999999Z', ['2025-01-01 00:00 +00:00']];
        yield 'a range that ends where the next day starts' => ['UTC', TrendIntervalEnum::DAY, '2025-01-01T23:59Z', '2025-01-02T00:00Z', ['2025-01-01 00:00 +00:00', '2025-01-02 00:00 +00:00']];
        yield 'the days of the time zone, not of UTC' => ['Asia/Kolkata', TrendIntervalEnum::DAY, '2024-12-31T19:00Z', '2025-01-01T19:00Z', ['2025-01-01 00:00 +05:30', '2025-01-02 00:00 +05:30']];
        yield 'midnight that the clock skips' => ['Africa/Cairo', TrendIntervalEnum::DAY, '2025-04-24T12:00Z', '2025-04-26T12:00Z', ['2025-04-24 00:00 +02:00', '2025-04-25 01:00 +03:00', '2025-04-26 00:00 +03:00']];
        yield 'midnight that happens twice' => ['America/Havana', TrendIntervalEnum::DAY, '2025-11-01T12:00Z', '2025-11-03T12:00Z', ['2025-11-01 00:00 -04:00', '2025-11-02 00:00 -04:00', '2025-11-03 00:00 -05:00']];
        yield 'a range that starts before the second midnight' => ['Antarctica/Casey', TrendIntervalEnum::DAY, '2010-03-04T13:30Z', '2010-03-04T16:00Z', ['2010-03-04 00:00 +11:00', '2010-03-05 00:00 +08:00']];
        yield 'a clock that returns to the day before' => ['America/St_Johns', TrendIntervalEnum::DAY, '2010-11-07T02:45Z', '2010-11-08T05:00Z', ['2010-11-07 00:00 -02:30', '2010-11-08 00:00 -03:30']];
        yield 'a day that the time zone skipped' => ['Pacific/Apia', TrendIntervalEnum::DAY, '2011-12-29T12:00Z', '2012-01-01T00:00Z', ['2011-12-29 00:00 -10:00', '2011-12-31 00:00 +14:00', '2012-01-01 00:00 +14:00']];
        yield 'a day that happened twice' => ['Pacific/Kwajalein', TrendIntervalEnum::DAY, '1969-09-29T00:00Z', '1969-10-02T00:00Z', ['1969-09-29 00:00 +11:00', '1969-09-30 00:00 +11:00', '1969-10-01 00:00 -12:00']];
        yield 'hours that start at the full hour of the time zone' => ['Asia/Kolkata', TrendIntervalEnum::HOUR, '2025-01-01T00:10Z', '2025-01-01T02:00Z', ['2025-01-01 05:00 +05:30', '2025-01-01 06:00 +05:30', '2025-01-01 07:00 +05:30']];
        yield 'an hour that the clock skips' => ['Africa/Cairo', TrendIntervalEnum::HOUR, '2025-04-24T21:00Z', '2025-04-24T22:00Z', ['2025-04-24 23:00 +02:00', '2025-04-25 01:00 +03:00']];
        yield 'an hour that happens twice' => ['America/Havana', TrendIntervalEnum::HOUR, '2025-11-02T04:00Z', '2025-11-02T06:00Z', ['2025-11-02 00:00 -04:00', '2025-11-02 00:00 -05:00', '2025-11-02 01:00 -05:00']];
        // Not daylight saving time: setTimestamp() of PHP cannot pass such a change.
        yield 'an hour that repeats because the time zone changes' => ['Africa/Sao_Tome', TrendIntervalEnum::HOUR, '2019-01-01T00:00Z', '2019-01-01T02:00Z', ['2019-01-01 01:00 +01:00', '2019-01-01 01:00 +00:00', '2019-01-01 02:00 +00:00']];
        yield 'a clock that skips half an hour' => ['Australia/Lord_Howe', TrendIntervalEnum::HOUR, '2025-10-04T14:30Z', '2025-10-04T16:00Z', ['2025-10-05 01:00 +10:30', '2025-10-05 02:30 +11:00', '2025-10-05 03:00 +11:00']];
        yield 'weeks that start on Monday' => ['Africa/Cairo', TrendIntervalEnum::WEEK, '2025-01-05T12:00Z', '2025-01-13T12:00Z', ['2024-12-30 00:00 +02:00', '2025-01-06 00:00 +02:00', '2025-01-13 00:00 +02:00']];
        yield 'a week from Monday itself' => ['UTC', TrendIntervalEnum::WEEK, '2025-01-06T00:00Z', '2025-01-06T00:00Z', ['2025-01-06 00:00 +00:00']];
        yield 'months from any day of the first one' => ['UTC', TrendIntervalEnum::MONTH, '2023-12-31T12:00Z', '2024-03-01T00:00Z', ['2023-12-01 00:00 +00:00', '2024-01-01 00:00 +00:00', '2024-02-01 00:00 +00:00', '2024-03-01 00:00 +00:00']];
        yield 'the last year that the storage holds' => ['+14:00', TrendIntervalEnum::MONTH, '9999-12-01T12:00Z', '9999-12-31T23:59Z', ['9999-12-01 00:00 +14:00', '10000-01-01 00:00 +14:00']];
    }

    public function testEveryRecentClockChangeOfEveryTimeZoneGivesConsecutivePeriods(): void
    {
        $changes = 0;
        foreach (DateTimeZone::listIdentifiers() as $name) {
            $zone = new DateTimeZone($name);
            // The first entry is the start of the search and no change.
            foreach (array_slice($zone->getTransitions(946684800, 1893456000), 1) as $change) {
                ++$changes;
                $after = new DateTimeImmutable('@' . ($change['ts'] - 7200));
                $before = new DateTimeImmutable('@' . ($change['ts'] + 7200));
                foreach ([[TrendIntervalEnum::HOUR, 3600], [TrendIntervalEnum::DAY, 108000]] as [$interval, $longest]) {
                    $place = "$name {$change['time']} $interval->value";
                    $periods = TrendPeriods::between($after, $before, $interval, $zone);
                    self::assertNotNull($periods, $place);
                    $starts = array_map(static fn(TrendPointDTO $point): int => $point->start->getTimestamp(), $periods->points([]));
                    self::assertLessThanOrEqual($after->getTimestamp(), $starts[0], $place);
                    self::assertGreaterThan($before->getTimestamp() - $longest, $starts[count($starts) - 1], $place);
                    for ($i = 1; $i < count($starts); ++$i) {
                        self::assertGreaterThan($starts[$i - 1], $starts[$i], $place);
                        self::assertLessThanOrEqual($starts[$i - 1] + $longest, $starts[$i], $place);
                    }
                }
            }
        }
        $this->assertGreaterThan(100, $changes);
    }

    public function testAnHourAfterAChangeOfSecondsEndsAtTheFullHour(): void
    {
        // On 1 October 1900 the clock in Cairo went back from 00:00:00 to 23:54:51.
        $periods = TrendPeriods::between(new DateTimeImmutable('1900-09-30T21:00:00Z'), new DateTimeImmutable('1900-09-30T22:00:00Z'), TrendIntervalEnum::HOUR, new DateTimeZone('Africa/Cairo'));

        $this->assertSame(
            ['1900-09-30 23:00:00', '1900-09-30 23:54:51', '1900-10-01 00:00:00'],
            array_map(static fn(TrendPointDTO $point): string => $point->start->format('Y-m-d H:i:s'), $periods?->points([]) ?? []),
        );
    }

    public function testARangeCanHaveAThousandPeriods(): void
    {
        // 999 hours after the first one. The hours before the range do not count.
        $last = new DateTimeImmutable('2025-01-01T23:30Z')->modify('+999 hours');

        $this->assertCount(1000, self::starts('UTC', TrendIntervalEnum::HOUR, '2025-01-01T23:30Z', $last->format(DATE_ATOM)));
        $this->assertNull(TrendPeriods::between(new DateTimeImmutable('2025-01-01T23:30Z'), $last->modify('+30 minutes'), TrendIntervalEnum::HOUR, new DateTimeZone('UTC')));
    }

    public function testTheSqlHoldsTheStartOfEveryPeriodInMicroseconds(): void
    {
        $periods = TrendPeriods::between(new DateTimeImmutable('1969-12-31T12:00Z'), new DateTimeImmutable('1970-01-02T12:00Z'), TrendIntervalEnum::DAY, new DateTimeZone('UTC'));

        $this->assertSame("INTERVAL(TIMESTAMPDIFF(MICROSECOND, '1970-01-01', occurred_at), -86400000000, 0000000, 86400000000)", $periods?->numberSql('occurred_at'));
    }

    public function testAPeriodWithoutARowHasNoEvents(): void
    {
        $points = self::threeDays()->points([['period' => '3', 'events' => '7'], ['period' => 1, 'events' => 2]]);

        $this->assertSame([2, 0, 7], array_map(static fn(TrendPointDTO $point): int => $point->events, $points));
    }

    /** @param array<string, mixed> $row */
    #[DataProvider('invalidRows')]
    public function testAnInvalidRowIsRejected(array $row, string $column): void
    {
        $this->expectException(RowHydrationException::class);
        $this->expectExceptionMessage($column);

        self::threeDays()->points([$row]);
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function invalidRows(): iterable
    {
        yield 'before the first period' => [['period' => 0, 'events' => 1], 'period'];
        yield 'after the last period' => [['period' => 4, 'events' => 1], 'period'];
        yield 'no period' => [['events' => 1], 'period'];
        yield 'no count' => [['period' => 1], 'events'];
    }

    private static function threeDays(): TrendPeriods
    {
        $periods = TrendPeriods::between(new DateTimeImmutable('2025-01-01T12:00Z'), new DateTimeImmutable('2025-01-03T12:00Z'), TrendIntervalEnum::DAY, new DateTimeZone('UTC'));
        self::assertNotNull($periods);

        return $periods;
    }

    /** @return list<string> */
    private static function starts(string $zone, TrendIntervalEnum $interval, string $after, string $before): array
    {
        $periods = TrendPeriods::between(new DateTimeImmutable($after), new DateTimeImmutable($before), $interval, new DateTimeZone($zone));
        self::assertNotNull($periods);

        return array_map(static function (TrendPointDTO $point) use ($zone): string {
            self::assertSame($zone, $point->start->getTimezone()->getName());
            self::assertSame('00.000000', $point->start->format('s.u'));

            return $point->start->format('Y-m-d H:i P');
        }, $periods->points([]));
    }
}
