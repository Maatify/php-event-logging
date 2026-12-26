<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Common\Repository\Mysql;

use DateTimeImmutable;
use DateTimeZone;
use JsonException;
use Maatify\EventLogging\Exception\RowHydrationException;

/**
 * Reads typed values from a fetched row and refuses to invent a missing required one.
 *
 * @internal
 */
final readonly class RowReader
{
    private const string STORED_DATE = '/\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}(?:\.\d{1,6})?\z/';

    /** @param array<string, mixed> $row */
    public function __construct(private array $row) {}

    /** @throws RowHydrationException When the column is absent, null or not a string. */
    public function requiredString(string $column): string
    {
        return $this->nullableString($column) ?? throw RowHydrationException::invalidColumn($column);
    }

    /** Returns null when the column is absent, null or not a string. */
    public function nullableString(string $column): ?string
    {
        $value = $this->row[$column] ?? null;

        return is_string($value) ? $value : null;
    }

    /** @throws RowHydrationException When the column is absent, null or not an integer that PHP can hold. */
    public function requiredInt(string $column): int
    {
        return $this->nullableInt($column) ?? throw RowHydrationException::invalidColumn($column);
    }

    /**
     * Reads an optional integer without changing its value.
     *
     * An unsigned 64-bit column can hold more than PHP_INT_MAX, and a cast would silently return another number.
     *
     * @throws RowHydrationException When the column holds anything but an integer that PHP can hold.
     */
    public function nullableInt(string $column): ?int
    {
        $value = $this->row[$column] ?? null;
        if ($value === null || is_int($value)) {
            return $value;
        }

        if (! is_string($value) || (string) (int) $value !== $value) {
            throw RowHydrationException::invalidColumn($column);
        }

        return (int) $value;
    }

    /**
     * Reads an optional identifier of the host as text. An integer comes from a table that the host has not altered.
     *
     * @throws RowHydrationException When the column holds anything but text or an integer.
     */
    public function nullableId(string $column): ?string
    {
        $value = $this->row[$column] ?? null;
        if ($value !== null && ! is_int($value) && ! is_string($value)) {
            throw RowHydrationException::invalidColumn($column);
        }

        return $value === null ? null : (string) $value;
    }

    /**
     * Reads a stored UTC date.
     *
     * @throws RowHydrationException When the column is absent, null or not a valid date.
     */
    public function requiredDate(string $column): DateTimeImmutable
    {
        return $this->nullableDate($column) ?? throw RowHydrationException::invalidColumn($column);
    }

    /**
     * Reads an optional stored UTC date.
     *
     * Only the `DATETIME` text form is accepted. PHP would otherwise resolve relative text such as `now` and roll
     * a zero date or 30 February over to another day.
     *
     * @throws RowHydrationException When the column holds anything but an existing date and time.
     */
    public function nullableDate(string $column): ?DateTimeImmutable
    {
        $value = $this->row[$column] ?? null;
        if ($value === null) {
            return null;
        }

        if (! is_string($value) || preg_match(self::STORED_DATE, $value) !== 1) {
            throw RowHydrationException::invalidColumn($column);
        }

        $format = str_contains($value, '.') ? '!Y-m-d H:i:s.u' : '!Y-m-d H:i:s';
        $date = DateTimeImmutable::createFromFormat($format, $value, new DateTimeZone('UTC'));
        if ($date === false || $date->format('Y-m-d H:i:s') !== substr($value, 0, 19)) {
            throw RowHydrationException::invalidColumn($column);
        }

        return $date;
    }

    /**
     * Reads a JSON object or list. Null, scalar and undecodable JSON are returned as null.
     *
     * @return array<mixed>|null
     */
    public function jsonArray(string $column): ?array
    {
        $value = $this->nullableString($column);
        if ($value === null || $value === '') {
            return null;
        }

        try {
            $decoded = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        return is_array($decoded) ? $decoded : null;
    }
}
