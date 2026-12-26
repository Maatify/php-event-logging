<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DiagnosticsTelemetry\Exception;

use Maatify\EventLogging\Exception\EventLoggingExceptionInterface;
use Maatify\Exceptions\Exception\Validation\InvalidArgumentMaatifyException;

/** Rejects an invalid filter of an admin page of diagnostics telemetry events, and an invalid argument of a report. */
final class DiagnosticsTelemetryAdminQueryInvalidArgumentException extends InvalidArgumentMaatifyException implements EventLoggingExceptionInterface
{
    public static function invalidId(string $field): self
    {
        return new self("Invalid DiagnosticsTelemetry Admin Query ID: {$field}");
    }

    public static function invalidLength(string $field): self
    {
        return new self("Invalid DiagnosticsTelemetry Admin Query length: {$field}");
    }

    public static function invalidEncoding(string $field): self
    {
        return new self("Invalid DiagnosticsTelemetry Admin Query UTF-8 encoding: {$field}");
    }

    public static function invalidDateRange(): self
    {
        return new self("Invalid DiagnosticsTelemetry Admin Query date range: after must be before or equal to before");
    }

    /** The year of the date in UTC is below 0 or above 9999. */
    public static function dateOutOfRange(string $field): self
    {
        return new self('Invalid DiagnosticsTelemetry Admin Query date outside the years 0 to 9999 in UTC: ' . $field);
    }

    public static function missingDateRange(): self
    {
        return new self('Invalid DiagnosticsTelemetry Admin Query date range: a report needs after and before');
    }

    public static function invalidTop(int $max): self
    {
        return new self('Invalid DiagnosticsTelemetry Admin Query top: it must be from 1 to ' . $max);
    }

    public static function tooManyPeriods(int $max): self
    {
        return new self('Invalid DiagnosticsTelemetry Admin Query date range: a trend can have at most ' . $max . ' periods');
    }
}
