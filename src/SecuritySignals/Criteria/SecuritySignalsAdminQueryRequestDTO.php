<?php

declare(strict_types=1);

namespace Maatify\EventLogging\SecuritySignals\Criteria;

use DateTimeImmutable;
use JsonSerializable;
use Maatify\EventLogging\Common\DateTimeFormat;
use Maatify\EventLogging\Common\HostId;
use Maatify\EventLogging\SecuritySignals\Exception\SecuritySignalsAdminQueryInvalidArgumentException;

/**
 * Filters, page and sort order of one admin page of security signals.
 *
 * Text is trimmed, and blank text means no filter. Text that is longer than its column or not
 * valid UTF-8 is rejected. The sort fields have their own limits.
 *
 * The sort key and direction fall back separately: an unsupported key becomes `occurred_at` and an unsupported
 * direction becomes `DESC`. An unsupported key with `ASC` therefore returns the oldest events first.
 *
 * An ID of the host is an integer from 1, or text of 1 to 64 visible ASCII characters. It is held as text.
 */
final readonly class SecuritySignalsAdminQueryRequestDTO implements JsonSerializable
{
    public ?string $actorType;
    public ?string $actorId;
    public ?string $signalType;
    public ?string $severity;
    public ?string $requestId;
    public ?string $correlationId;
    public ?DateTimeImmutable $after;
    public ?DateTimeImmutable $before;
    public int|string|null $page;
    public int|string|null $perPage;
    public ?string $sortBy;
    public ?string $sortDirection;

    /**
     * @param DateTimeImmutable|null $after Earliest event time, inclusive.
     * @param DateTimeImmutable|null $before Latest event time, inclusive.
     * @param int|string|null $page Page number, starting at 1. The repository normalizes it.
     * @param int|string|null $perPage Events per page. The repository normalizes it.
     * @param string|null $sortBy Only `occurred_at` is supported; another key of up to 64 characters is replaced by
     *     it.
     * @param string|null $sortDirection `ASC` or `DESC`, in any letter case; another value of up to 4 characters
     *     means `DESC`.
     * @throws SecuritySignalsAdminQueryInvalidArgumentException When text is too long or not valid UTF-8, an ID is
     *     not valid, the UTC year of a date is not from 0 to 9999, or `$after` is later than `$before`.
     */
    public function __construct(
        ?string $actorType = null,
        int|string|null $actorId = null,
        ?string $signalType = null,
        ?string $severity = null,
        ?string $requestId = null,
        ?string $correlationId = null,
        ?DateTimeImmutable $after = null,
        ?DateTimeImmutable $before = null,
        int|string|null $page = null,
        int|string|null $perPage = null,
        ?string $sortBy = null,
        ?string $sortDirection = null,
    ) {
        $this->actorType = self::normalizeNullableString($actorType, 'actorType', 32);
        $this->actorId = self::normalizeNullableId($actorId, 'actorId');
        $this->signalType = self::normalizeNullableString($signalType, 'signalType', 100);
        $this->severity = self::normalizeNullableString($severity, 'severity', 16);
        $this->requestId = self::normalizeNullableString($requestId, 'requestId', 64);
        $this->correlationId = self::normalizeNullableString($correlationId, 'correlationId', 36);

        foreach (['after' => $after, 'before' => $before] as $field => $date) {
            if ($date !== null && !DateTimeFormat::fitsStorage($date)) {
                throw SecuritySignalsAdminQueryInvalidArgumentException::dateOutOfRange($field);
            }
        }
        if ($after !== null && $before !== null && $after > $before) {
            throw SecuritySignalsAdminQueryInvalidArgumentException::invalidDateRange();
        }
        $this->after = $after;
        $this->before = $before;

        $this->page = $page;
        $this->perPage = $perPage;

        $normalizedSortBy = self::normalizeNullableString($sortBy, 'sortBy', 64);
        $this->sortBy = $normalizedSortBy === 'occurred_at' ? 'occurred_at' : null;

        $normalizedSortDirection = self::normalizeNullableString($sortDirection, 'sortDirection', 4);
        $this->sortDirection = $normalizedSortDirection !== null
            && in_array(strtoupper($normalizedSortDirection), ['ASC', 'DESC'], true)
                ? strtoupper($normalizedSortDirection)
                : null;
    }

    /**
     * Counts characters, not bytes.
     *
     * @throws SecuritySignalsAdminQueryInvalidArgumentException When the text is not valid UTF-8.
     */
    private static function utf8Length(string $value, string $field): int
    {
        $length = preg_match_all('/./us', $value);

        if ($length === false) {
            throw SecuritySignalsAdminQueryInvalidArgumentException::invalidEncoding($field);
        }

        return $length;
    }

    /**
     * Trims the value and returns null when nothing is left.
     *
     * @param int $maxLength Longest accepted text, in characters.
     * @throws SecuritySignalsAdminQueryInvalidArgumentException When the text is too long or not valid UTF-8.
     */
    private static function normalizeNullableString(
        ?string $value,
        string $field,
        int $maxLength,
    ): ?string {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        if ($trimmed === '') {
            return null;
        }

        if (self::utf8Length($trimmed, $field) > $maxLength) {
            throw SecuritySignalsAdminQueryInvalidArgumentException::invalidLength($field);
        }

        return $trimmed;
    }

    /**
     * Trims text and returns null when nothing is left.
     *
     * @throws SecuritySignalsAdminQueryInvalidArgumentException When the ID is not valid.
     */
    private static function normalizeNullableId(int|string|null $id, string $field): ?string
    {
        $id = HostId::trim($id);
        if ($id !== null && ! HostId::isValid($id)) {
            throw SecuritySignalsAdminQueryInvalidArgumentException::invalidId($field);
        }

        return HostId::toText($id);
    }

    /**
     * Dates use ISO 8601 with microseconds and offset.
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'actorType' => $this->actorType,
            'actorId' => $this->actorId,
            'signalType' => $this->signalType,
            'severity' => $this->severity,
            'requestId' => $this->requestId,
            'correlationId' => $this->correlationId,
            'after' => $this->after?->format(DateTimeFormat::SERIALIZED),
            'before' => $this->before?->format(DateTimeFormat::SERIALIZED),
            'page' => $this->page,
            'perPage' => $this->perPage,
            'sortBy' => $this->sortBy,
            'sortDirection' => $this->sortDirection,
        ];
    }
}
