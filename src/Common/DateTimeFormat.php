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

    /**
     * Formats an instant for a `DATETIME(6)` column, which stores UTC without an offset.
     */
    public static function toUtcStorage(DateTimeInterface $dateTime): string
    {
        return DateTimeImmutable::createFromInterface($dateTime)
            ->setTimezone(new DateTimeZone('UTC'))
            ->format(self::STORAGE);
    }
}
