<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DiagnosticsTelemetry\Criteria;

use DateTimeImmutable;
use JsonSerializable;
use Maatify\EventLogging\Common\DateTimeFormat;
use Maatify\EventLogging\Common\HostId;
use Maatify\EventLogging\DiagnosticsTelemetry\Exception\DiagnosticsTelemetryAdminQueryInvalidArgumentException;

/**
 * Filters, page and sort order of one admin page of diagnostics telemetry events.
 *
 * Text is trimmed, and blank text means no filter. Text that is longer than its column or not
 * valid UTF-8 is rejected. The sort fields have their own limits.
 *
 * The sort key and direction fall back separately: an unsupported key becomes `occurred_at` and an unsupported
 * direction becomes `DESC`. An unsupported key with `ASC` therefore returns the oldest events first.
 *
 * An ID of the host is an integer from 1, or text of 1 to 64 visible ASCII characters. It is held as text.
 */
final readonly class DiagnosticsTelemetryAdminQueryRequestDTO implements JsonSerializable
{
    public ?string $actorType;
    public ?string $actorId;
    public ?string $eventKey;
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
     * @throws DiagnosticsTelemetryAdminQueryInvalidArgumentException When text is too long or not valid UTF-8, an ID
     *     is not valid, the UTC year of a date is not from 0 to 9999, or `$after` is later than `$before`.
     */
    public function __construct(
        ?string $actorType = null,
        int|string|null $actorId = null,
        ?string $eventKey = null,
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
        $this->actorType = self::normalizeString($actorType, 32, 'actorType');
        $this->eventKey = self::normalizeString($eventKey, 255, 'eventKey');
        $this->severity = self::normalizeString($severity, 16, 'severity');
        $this->requestId = self::normalizeString($requestId, 64, 'requestId');
        $this->correlationId = self::normalizeString($correlationId, 36, 'correlationId');

        $this->sortBy = self::normalizeSortBy($sortBy);
        $this->sortDirection = self::normalizeSortDirection($sortDirection);

        $this->actorId = self::normalizeNullableId($actorId, 'actorId');

        foreach (['after' => $after, 'before' => $before] as $field => $date) {
            if ($date !== null && !DateTimeFormat::fitsStorage($date)) {
                throw DiagnosticsTelemetryAdminQueryInvalidArgumentException::dateOutOfRange($field);
            }
        }
        if ($after !== null && $before !== null && $after > $before) {
            throw DiagnosticsTelemetryAdminQueryInvalidArgumentException::invalidDateRange();
        }
        $this->after = $after;
        $this->before = $before;

        $this->page = $page;
        $this->perPage = $perPage;
    }

    /**
     * Trims the value and returns null when nothing is left.
     *
     * @param int $maxLength Longest accepted text, in characters.
     * @throws DiagnosticsTelemetryAdminQueryInvalidArgumentException When the text is too long or not valid UTF-8.
     */
    private static function normalizeString(?string $value, int $maxLength, string $field): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        $length = preg_match_all('/./us', $trimmed);
        if ($length === false || $length === 0) {
            throw DiagnosticsTelemetryAdminQueryInvalidArgumentException::invalidEncoding($field);
        }

        if ($length > $maxLength) {
            throw DiagnosticsTelemetryAdminQueryInvalidArgumentException::invalidLength($field);
        }

        return $trimmed;
    }

    /**
     * Returns null for an unsupported key, so the default key applies.
     *
     * @throws DiagnosticsTelemetryAdminQueryInvalidArgumentException When the text is too long or not valid UTF-8.
     */
    private static function normalizeSortBy(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        $length = preg_match_all('/./us', $trimmed);
        if ($length === false || $length === 0) {
            throw DiagnosticsTelemetryAdminQueryInvalidArgumentException::invalidEncoding('sortBy');
        }

        if ($length > 64) {
            throw DiagnosticsTelemetryAdminQueryInvalidArgumentException::invalidLength('sortBy');
        }

        if ($trimmed === 'occurred_at') {
            return $trimmed;
        }

        return null;
    }

    /**
     * Returns null for an unsupported direction, so the default direction applies.
     *
     * @throws DiagnosticsTelemetryAdminQueryInvalidArgumentException When the text is too long or not valid UTF-8.
     */
    private static function normalizeSortDirection(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = strtoupper(trim($value));
        if ($trimmed === '') {
            return null;
        }

        $length = preg_match_all('/./us', $trimmed);
        if ($length === false || $length === 0) {
            throw DiagnosticsTelemetryAdminQueryInvalidArgumentException::invalidEncoding('sortDirection');
        }

        if ($length > 4) {
            throw DiagnosticsTelemetryAdminQueryInvalidArgumentException::invalidLength('sortDirection');
        }

        if ($trimmed === 'ASC' || $trimmed === 'DESC') {
            return $trimmed;
        }

        return null;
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
            'eventKey' => $this->eventKey,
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

    /**
     * Trims text and returns null when nothing is left.
     *
     * @throws DiagnosticsTelemetryAdminQueryInvalidArgumentException When the ID is not valid.
     */
    private static function normalizeNullableId(int|string|null $id, string $field): ?string
    {
        $id = HostId::trim($id);
        if ($id !== null && ! HostId::isValid($id)) {
            throw DiagnosticsTelemetryAdminQueryInvalidArgumentException::invalidId($field);
        }

        return HostId::toText($id);
    }
}
