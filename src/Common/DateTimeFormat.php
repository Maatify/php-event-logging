<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Common;

use DateTimeInterface;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Date formats shared by the package's storage adapters and serialized DTOs.
 *
 * @internal
 */
final class DateTimeFormat
{
    /** ISO 8601 with microseconds and offset, so a serialized cursor identifies the exact stored instant. */
    public const string SERIALIZED = 'Y-m-d\TH:i:s.uP';

    private const string STORAGE = 'Y-m-d H:i:s.u';

    /** Tells whether a `DATETIME(6)` column can hold the instant: its UTC year must be from 0 to 9999. */
    public static function fitsStorage(DateTimeInterface $dateTime): bool
    {
        $year = (int) self::toUtc($dateTime)->format('Y');

        return $year >= 0 && $year <= 9999;
    }

    /**
     * Formats an instant for a `DATETIME(6)` column, which stores UTC without an offset.
     */
    public static function toUtcStorage(DateTimeInterface $dateTime): string
    {
        return self::toUtc($dateTime)->format(self::STORAGE);
    }

    private static function toUtc(DateTimeInterface $dateTime): DateTimeImmutable
    {
        return DateTimeImmutable::createFromInterface($dateTime)->setTimezone(new DateTimeZone('UTC'));
    }
}
