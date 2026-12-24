<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DiagnosticsTelemetry\Exception;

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
}
