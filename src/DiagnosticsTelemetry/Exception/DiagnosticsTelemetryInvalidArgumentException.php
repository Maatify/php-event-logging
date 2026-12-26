<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DiagnosticsTelemetry\Exception;

use Maatify\EventLogging\Common\HostId;
use Maatify\EventLogging\Exception\EventLoggingExceptionInterface;
use Maatify\Exceptions\Exception\Validation\InvalidArgumentMaatifyException;

/**
 * Rejects an invalid diagnostics telemetry command value or primitive query.
 */
final class DiagnosticsTelemetryInvalidArgumentException extends InvalidArgumentMaatifyException implements EventLoggingExceptionInterface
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
}
