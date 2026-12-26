<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuditTrail\Criteria;

use DateTimeImmutable;
use Maatify\EventLogging\AuditTrail\Exception\AuditTrailInvalidArgumentException;
use Maatify\EventLogging\Common\DateTimeFormat;
use Maatify\EventLogging\Common\HostId;

/**
 * Filters and position of one page of audit trail events, newest first.
 *
 * Filters compare the whole value and are combined; an omitted filter matches everything. The collation of the shipped
 * tables treats some different texts as equal, such as those that differ only in letter case, accents or emoji.
 * IDs are compared exactly. To continue after a page, pass the time and ID of its last event as the cursor.
 */
final readonly class AuditTrailQueryDTO implements \JsonSerializable
{
    public ?string $actorId;
    public ?string $entityId;
    public ?string $subjectId;

    /**
     * @param DateTimeImmutable|null $after Earliest event time, inclusive.
     * @param DateTimeImmutable|null $before Latest event time, inclusive.
     * @param DateTimeImmutable|null $cursorOccurredAt Time of the last event already read. Needs `$cursorId`.
     * @param int|null $cursorId ID of the last event already read. Needs `$cursorOccurredAt`.
     * @param int $limit Page size; the MySQL adapter raises values below 1 to 1.
     * @throws AuditTrailInvalidArgumentException When an ID is not valid, only one of the two cursor
     *     values is given, or the UTC year of a date is not from 0 to 9999.
     */
    public function __construct(
        public ?string $actorType = null,
        int|string|null $actorId = null,
        public ?string $eventKey = null,
        public ?string $entityType = null,
        int|string|null $entityId = null,
        public ?string $subjectType = null,
        int|string|null $subjectId = null,
        public ?string $requestId = null,
        public ?string $correlationId = null,
        public ?DateTimeImmutable $after = null,
        public ?DateTimeImmutable $before = null,
        public ?DateTimeImmutable $cursorOccurredAt = null,
        public ?int $cursorId = null,
        public int $limit = 50,
    ) {
        foreach (['actorId' => $actorId, 'entityId' => $entityId, 'subjectId' => $subjectId] as $field => $id) {
            if ($id !== null && ! HostId::isValid($id)) {
                throw AuditTrailInvalidArgumentException::invalidId($field);
            }
        }
        $this->actorId = HostId::toText($actorId);
        $this->entityId = HostId::toText($entityId);
        $this->subjectId = HostId::toText($subjectId);
        if (($this->cursorOccurredAt === null) !== ($this->cursorId === null)) {
            throw AuditTrailInvalidArgumentException::incompleteCursor();
        }
        foreach (['after' => $this->after, 'before' => $this->before, 'cursorOccurredAt' => $this->cursorOccurredAt] as $field => $date) {
            if ($date !== null && !DateTimeFormat::fitsStorage($date)) {
                throw AuditTrailInvalidArgumentException::dateOutOfRange($field);
            }
        }
    }

    /**
     * Dates use ISO 8601 with microseconds and offset.
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): mixed
    {
        return [
            'actorType' => $this->actorType,
            'actorId' => $this->actorId,
            'eventKey' => $this->eventKey,
            'entityType' => $this->entityType,
            'entityId' => $this->entityId,
            'subjectType' => $this->subjectType,
            'subjectId' => $this->subjectId,
            'requestId' => $this->requestId,
            'correlationId' => $this->correlationId,
            'after' => $this->after?->format(DateTimeFormat::SERIALIZED),
            'before' => $this->before?->format(DateTimeFormat::SERIALIZED),
            'cursorOccurredAt' => $this->cursorOccurredAt?->format(DateTimeFormat::SERIALIZED),
            'cursorId' => $this->cursorId,
            'limit' => $this->limit,
        ];
    }

}
