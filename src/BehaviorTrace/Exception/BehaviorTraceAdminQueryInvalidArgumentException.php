<?php

declare(strict_types=1);

namespace Maatify\EventLogging\BehaviorTrace\Exception;

use Maatify\EventLogging\Exception\EventLoggingExceptionInterface;
use Maatify\Exceptions\Exception\Validation\InvalidArgumentMaatifyException;

/** Rejects an invalid filter of an admin page of behavior trace events, and an invalid argument of a report. */
final class BehaviorTraceAdminQueryInvalidArgumentException extends InvalidArgumentMaatifyException implements EventLoggingExceptionInterface
{
    public static function invalidId(string $field): self
    {
        return new self('Invalid BehaviorTrace Admin Query ID: ' . $field);
    }

    public static function invalidLength(string $field): self
    {
        return new self('Invalid BehaviorTrace Admin Query length: ' . $field);
    }

    public static function invalidEncoding(string $field): self
    {
        return new self('Invalid BehaviorTrace Admin Query UTF-8 encoding: ' . $field);
    }

    public static function invalidDateRange(): self
    {
        return new self('Invalid BehaviorTrace Admin Query date range: after must be before or equal to before');
    }

    /** The year of the date in UTC is below 0 or above 9999. */
    public static function dateOutOfRange(string $field): self
    {
        return new self('Invalid BehaviorTrace Admin Query date outside the years 0 to 9999 in UTC: ' . $field);
    }

    public static function missingDateRange(): self
    {
        return new self('Invalid BehaviorTrace Admin Query date range: a report needs after and before');
    }

    public static function invalidTop(int $max): self
    {
        return new self('Invalid BehaviorTrace Admin Query top: it must be from 1 to ' . $max);
    }

    public static function tooManyPeriods(int $max): self
    {
        return new self('Invalid BehaviorTrace Admin Query date range: a trend can have at most ' . $max . ' periods');
    }
}
