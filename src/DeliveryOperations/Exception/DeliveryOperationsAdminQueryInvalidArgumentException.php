<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DeliveryOperations\Exception;

use Maatify\EventLogging\Exception\EventLoggingExceptionInterface;
use Maatify\Exceptions\Exception\Validation\InvalidArgumentMaatifyException;

/** Rejects an invalid filter of an admin page of delivery operations, and an invalid argument of a report. */
final class DeliveryOperationsAdminQueryInvalidArgumentException extends InvalidArgumentMaatifyException implements EventLoggingExceptionInterface
{
    public static function invalidId(string $field): self
    {
        return new self("Invalid DeliveryOperations Admin Query ID: {$field}");
    }
    public static function invalidRetryRange(): self
    {
        return new self("Invalid DeliveryOperations Admin Query retry range: attempt_no_min must be less than or equal to attempt_no_max");
    }
    public static function invalidRetryValue(string $field): self
    {
        return new self("Invalid DeliveryOperations Admin Query retry value: {$field}");
    }
    public static function invalidLength(string $field): self
    {
        return new self("Invalid DeliveryOperations Admin Query length: {$field}");
    }
    public static function invalidEncoding(string $field): self
    {
        return new self("Invalid DeliveryOperations Admin Query UTF-8 encoding: {$field}");
    }
    public static function invalidDateRange(string $rangeName): self
    {
        return new self("Invalid DeliveryOperations Admin Query date range: {$rangeName} after must be before or equal to before");
    }
    public static function invalidNullState(string $field): self
    {
        return new self("Invalid DeliveryOperations Admin Query null-state input: {$field}");
    }
    public static function invalidMetadataCount(): self
    {
        return new self("Invalid DeliveryOperations Admin Query metadata filter count");
    }
    public static function invalidMetadataPath(): self
    {
        return new self("Invalid DeliveryOperations Admin Query metadata path or shape");
    }
    public static function invalidMetadataValue(): self
    {
        return new self("Invalid DeliveryOperations Admin Query metadata value type");
    }
    /** The year of the date in UTC is below 0 or above 9999. */
    public static function dateOutOfRange(string $field): self
    {
        return new self('Invalid DeliveryOperations Admin Query date outside the years 0 to 9999 in UTC: ' . $field);
    }

    public static function missingDateRange(): self
    {
        return new self('Invalid DeliveryOperations Admin Query date range: a report needs after and before');
    }

    public static function invalidTop(int $max): self
    {
        return new self('Invalid DeliveryOperations Admin Query top: it must be from 1 to ' . $max);
    }

    public static function tooManyPeriods(int $max): self
    {
        return new self('Invalid DeliveryOperations Admin Query date range: a trend can have at most ' . $max . ' periods');
    }
}
