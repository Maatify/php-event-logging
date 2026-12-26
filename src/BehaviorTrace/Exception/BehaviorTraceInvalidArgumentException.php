<?php

declare(strict_types=1);

namespace Maatify\EventLogging\BehaviorTrace\Exception;

use Maatify\EventLogging\Common\HostId;
use Maatify\EventLogging\Exception\EventLoggingExceptionInterface;
use Maatify\Exceptions\Exception\Validation\InvalidArgumentMaatifyException;

/**
 * Rejects an invalid behavior trace command value, primitive query or age of old events.
 */
final class BehaviorTraceInvalidArgumentException extends InvalidArgumentMaatifyException implements EventLoggingExceptionInterface
{
    /** Only one of the two cursor values was given. */
    public static function incompleteCursor(): self
    {
        return new self('Both cursorOccurredAt and cursorId are required to continue a page.');
    }
    /** A filter has an ID that no event can have. */
    public static function invalidId(string $field): self
    {
        return new self($field . ' ' . HostId::RULE);
    }
    /** The year of the date in UTC is below 0 or above 9999. */
    public static function dateOutOfRange(string $field): self
    {
        return new self('Date is outside the years 0 to 9999 in UTC: ' . $field);
    }
    /** The age of the events to move or delete is out of range. */
    public static function invalidAge(int $max): self
    {
        return new self('olderThanDays must be from 1 to ' . $max);
    }
}
