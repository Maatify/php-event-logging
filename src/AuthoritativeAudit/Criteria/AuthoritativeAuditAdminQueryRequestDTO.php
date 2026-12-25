<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuthoritativeAudit\Criteria;

use DateTimeImmutable;
use Maatify\EventLogging\Common\DateTimeFormat;
use JsonSerializable;
use Maatify\EventLogging\AuthoritativeAudit\Exception\AuthoritativeAuditAdminQueryInvalidArgumentException;

/**
 * Filters, page and sort order of one admin page of authoritative audit events.
 *
 * Text is trimmed, and blank text means no filter. Text that is longer than its column or not
 * valid UTF-8 is rejected. The sort fields have their own limits.
 *
 * The sort key and direction fall back separately: an unsupported key becomes `occurred_at` and an unsupported
 * direction becomes `DESC`. An unsupported key with `ASC` therefore returns the oldest events first.
 */
final readonly class AuthoritativeAuditAdminQueryRequestDTO implements JsonSerializable
{
    public ?string $eventId;
    public ?string $actorType;
    public ?int $actorId;
    public ?string $targetType;
    public ?int $targetId;
    public ?string $action;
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
     * @throws AuthoritativeAuditAdminQueryInvalidArgumentException When text is too long or not valid UTF-8, an ID is
     *     below 1, the UTC year of a date is not from 0 to 9999, or `$after` is later than `$before`.
     */
    public function __construct(
        ?string $eventId = null,
        ?string $actorType = null,
        ?int $actorId = null,
        ?string $targetType = null,
        ?int $targetId = null,
        ?string $action = null,
        ?string $correlationId = null,
        ?DateTimeImmutable $after = null,
        ?DateTimeImmutable $before = null,
        int|string|null $page = null,
        int|string|null $perPage = null,
        ?string $sortBy = null,
        ?string $sortDirection = null,
    ) {
        $this->eventId = self::normalizeString($eventId, 36, 'eventId');
        $this->actorType = self::normalizeString($actorType, 32, 'actorType');
        $this->targetType = self::normalizeString($targetType, 64, 'targetType');
        $this->action = self::normalizeString($action, 128, 'action');
        $this->correlationId = self::normalizeString($correlationId, 36, 'correlationId');

        $this->sortBy = self::normalizeSortBy($sortBy);
        $this->sortDirection = self::normalizeSortDirection($sortDirection);

        if ($actorId !== null && $actorId <= 0) {
            throw AuthoritativeAuditAdminQueryInvalidArgumentException::invalidId('actorId');
        }
        $this->actorId = $actorId;

        if ($targetId !== null && $targetId <= 0) {
            throw AuthoritativeAuditAdminQueryInvalidArgumentException::invalidId('targetId');
        }
        $this->targetId = $targetId;

        foreach (['after' => $after, 'before' => $before] as $field => $date) {
            if ($date !== null && !DateTimeFormat::fitsStorage($date)) {
                throw AuthoritativeAuditAdminQueryInvalidArgumentException::dateOutOfRange($field);
            }
        }
        if ($after !== null && $before !== null && $after > $before) {
            throw AuthoritativeAuditAdminQueryInvalidArgumentException::invalidDateRange();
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
     * @throws AuthoritativeAuditAdminQueryInvalidArgumentException When the text is too long or not valid UTF-8.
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
            throw AuthoritativeAuditAdminQueryInvalidArgumentException::invalidEncoding($field);
        }

        if ($length > $maxLength) {
            throw AuthoritativeAuditAdminQueryInvalidArgumentException::invalidLength($field);
        }

        return $trimmed;
    }

    /**
     * Returns null for an unsupported key, so the default key applies.
     *
     * @throws AuthoritativeAuditAdminQueryInvalidArgumentException When the text is too long or not valid UTF-8.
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
            throw AuthoritativeAuditAdminQueryInvalidArgumentException::invalidEncoding('sortBy');
        }

        if ($length > 64) {
            throw AuthoritativeAuditAdminQueryInvalidArgumentException::invalidLength('sortBy');
        }

        if ($trimmed === 'occurred_at') {
            return $trimmed;
        }

        return null;
    }

    /**
     * Returns null for an unsupported direction, so the default direction applies.
     *
     * @throws AuthoritativeAuditAdminQueryInvalidArgumentException When the text is too long or not valid UTF-8.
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
            throw AuthoritativeAuditAdminQueryInvalidArgumentException::invalidEncoding('sortDirection');
        }

        if ($length > 4) {
            throw AuthoritativeAuditAdminQueryInvalidArgumentException::invalidLength('sortDirection');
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
            'eventId' => $this->eventId,
            'actorType' => $this->actorType,
            'actorId' => $this->actorId,
            'targetType' => $this->targetType,
            'targetId' => $this->targetId,
            'action' => $this->action,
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
