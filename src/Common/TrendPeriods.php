<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Common;

use DateTimeImmutable;
use DateTimeZone;
use Maatify\EventLogging\Common\DTO\TrendPointDTO;
use Maatify\EventLogging\Common\Enum\TrendIntervalEnum;
use Maatify\EventLogging\Common\Repository\Mysql\RowReader;
use Maatify\EventLogging\Exception\RowHydrationException;

/**
 * The consecutive periods that cover the range of a trend.
 *
 * Every instant of the range is in exactly one period. PHP finds where they start, because MySQL knows time zones only
 * when the server has its time zone tables.
 *
 * @internal
 */
final readonly class TrendPeriods
{
    public const int MAX = 1000;

    /** @param non-empty-list<DateTimeImmutable> $starts */
    private function __construct(private array $starts) {}

    /**
     * The first period contains `$after` and the last one contains `$before`, which must not be earlier.
     *
     * Returns null when the range needs more than {@see self::MAX} periods.
     */
    public static function between(
        DateTimeImmutable $after,
        DateTimeImmutable $before,
        TrendIntervalEnum $interval,
        DateTimeZone $timeZone,
    ): ?self {
        // A day earlier, because a midnight that happens twice can be later than $after.
        $starts = [self::first($after->modify('-1 day')->setTimezone($timeZone), $interval)];
        while (($next = self::next($starts[count($starts) - 1], $interval)) <= $before) {
            if ($next <= $after) {
                $starts = [$next];
                continue;
            }

            $starts[] = $next;
            if (count($starts) > self::MAX) {
                return null;
            }
        }

        return new self($starts);
    }

    /**
     * SQL that gives the number of the period of a row, starting at 1. The rows must be inside the range.
     *
     * The starts are integers that this class calculated. As bound text, MySQL would compare them as floating point.
     *
     * MySQL has no 29 February in the year 0, so it numbers January and February of that year one day too late.
     *
     * @param string $column Trusted name of a `DATETIME(6)` column that holds UTC.
     */
    public function numberSql(string $column): string
    {
        $starts = array_map(static fn(DateTimeImmutable $start): string => $start->getTimestamp() . '000000', $this->starts);

        return "INTERVAL(TIMESTAMPDIFF(MICROSECOND, '1970-01-01', $column), " . implode(', ', $starts) . ')';
    }

    /**
     * Gives every period its count. A period without a row has no events.
     *
     * @param list<array<string, mixed>> $rows Rows with the integers `period`, from {@see self::numberSql()}, and
     *     `events`.
     *
     * @return non-empty-list<TrendPointDTO>
     *
     * @throws RowHydrationException When a row does not hold a period of this range and its count.
     */
    public function points(array $rows): array
    {
        $events = array_fill(1, count($this->starts), 0);
        foreach ($rows as $row) {
            $reader = new RowReader($row);
            $period = $reader->requiredInt('period');
            if (! isset($events[$period])) {
                throw RowHydrationException::invalidColumn('period');
            }
            $events[$period] = $reader->requiredInt('events');
        }

        return array_map(static fn(DateTimeImmutable $start, int $count): TrendPointDTO => new TrendPointDTO($start, $count), $this->starts, $events);
    }

    private static function first(DateTimeImmutable $local, TrendIntervalEnum $interval): DateTimeImmutable
    {
        [$year, $month, $day, $weekday] = self::date($local);

        return match ($interval) {
            TrendIntervalEnum::HOUR, TrendIntervalEnum::DAY => self::midnight($local, $year, $month, $day),
            TrendIntervalEnum::WEEK => self::midnight($local, $year, $month, $day - $weekday + 1),
            TrendIntervalEnum::MONTH => self::midnight($local, $year, $month, 1),
        };
    }

    private static function next(DateTimeImmutable $start, TrendIntervalEnum $interval): DateTimeImmutable
    {
        if ($interval === TrendIntervalEnum::HOUR) {
            $passed = (int) $start->format('i') * 60 + (int) $start->format('s');

            // setTimestamp() can go back to an earlier instant with the same local time when the time zone changes its offset.
            return (new DateTimeImmutable('@' . ($start->getTimestamp() + 3600 - $passed)))->setTimezone($start->getTimezone());
        }

        [$year, $month, $day, $weekday] = self::date($start);

        return match ($interval) {
            TrendIntervalEnum::DAY => self::midnight($start, $year, $month, $day + 1),
            // Not simply 7 days later, because a time zone that moved across the date line can have skipped the Monday.
            TrendIntervalEnum::WEEK => self::midnight($start, $year, $month, $day - $weekday + 8),
            TrendIntervalEnum::MONTH => self::midnight($start, $year, $month + 1, 1),
        };
    }

    /**
     * The first instant of a date. It is later than 00:00 when the clock skips midnight, and on the next date when the
     * time zone skipped the whole day.
     *
     * A month or day outside its limits moves to the date that it reaches, such as 32 January to 1 February.
     */
    private static function midnight(DateTimeImmutable $local, int $year, int $month, int $day): DateTimeImmutable
    {
        return $local->setDate($year, $month, $day)->setTime(0, 0);
    }

    /** @return array{int, int, int, int} Year, month, day, and day of the week from 1 for Monday. */
    private static function date(DateTimeImmutable $local): array
    {
        return [(int) $local->format('Y'), (int) $local->format('n'), (int) $local->format('j'), (int) $local->format('N')];
    }
}
