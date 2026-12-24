<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Common\Repository\Mysql;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use JsonException;
use Maatify\EventLogging\Exception\RowHydrationException;

/**
 * Reads typed values from a fetched row and refuses to invent a missing required one.
 *
 * @internal
 */
final readonly class RowReader
{
    /** @param array<string, mixed> $row */
    public function __construct(private array $row)
    {
    }

    /** @throws RowHydrationException When the column is absent, null or not a string. */
    public function requiredString(string $column): string
    {
        return $this->nullableString($column) ?? throw RowHydrationException::invalidColumn($column);
    }

    public function nullableString(string $column): ?string
    {
        $value = $this->row[$column] ?? null;

        return is_string($value) ? $value : null;
    }

    /** @throws RowHydrationException When the column is absent, null or not numeric. */
    public function requiredInt(string $column): int
    {
        return $this->nullableInt($column) ?? throw RowHydrationException::invalidColumn($column);
    }

    public function nullableInt(string $column): ?int
    {
        $value = $this->row[$column] ?? null;

        return is_numeric($value) ? (int) $value : null;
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
     * @throws RowHydrationException When the column holds an invalid date.
     */
    public function nullableDate(string $column): ?DateTimeImmutable
    {
        $value = $this->nullableString($column);
        if ($value === null) {
            return null;
        }

        if ($value === '') {
            throw RowHydrationException::invalidColumn($column);
        }

        try {
            return new DateTimeImmutable($value, new DateTimeZone('UTC'));
        } catch (Exception $exception) {
            throw RowHydrationException::invalidColumn($column, $exception);
        }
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
