<?php

declare(strict_types=1);

namespace Maatify\EventLogging\BehaviorTrace\Criteria;

use Maatify\EventLogging\BehaviorTrace\Exception\BehaviorTraceInvalidArgumentException;
use Maatify\EventLogging\Common\DateTimeFormat;
use Maatify\EventLogging\Common\HostId;

/**
 * Filters and position of one page of behavior trace events, newest first.
 *
 * Filters compare the whole value and are combined; an omitted filter matches everything. The collation of the shipped
 * tables treats some different texts as equal, such as those that differ only in letter case, accents or emoji.
 * IDs are compared exactly. To continue after a page, pass the time and ID of its last event as the cursor.
 */
final readonly class BehaviorTraceQueryDTO implements \JsonSerializable
{
    public ?string $actorId;
    public ?string $entityId;

    /**
     * @param \DateTimeImmutable|null $after Earliest event time, inclusive.
     * @param \DateTimeImmutable|null $before Latest event time, inclusive.
     * @param \DateTimeImmutable|null $cursorOccurredAt Time of the last event already read. Needs `$cursorId`.
     * @param int|null $cursorId ID of the last event already read. Needs `$cursorOccurredAt`.
     * @param int $limit Page size; the MySQL adapter raises values below 1 to 1.
     * @throws BehaviorTraceInvalidArgumentException When an ID is not valid, only one of the two cursor
     *     values is given, or the UTC year of a date is not from 0 to 9999.
     */
    public function __construct(
        public ?\DateTimeImmutable $after = null,
        public ?\DateTimeImmutable $before = null,
        public ?string $actorType = null,
        int|string|null $actorId = null,
        public ?string $entityType = null,
        int|string|null $entityId = null,
        public ?string $action = null,
        public ?string $requestId = null,
        public ?string $correlationId = null,
        public ?\DateTimeImmutable $cursorOccurredAt = null,
        public ?int $cursorId = null,
        public int $limit = 50,
    ) {
        foreach (['actorId' => $actorId, 'entityId' => $entityId] as $field => $id) {
            if ($id !== null && ! HostId::isValid($id)) {
                throw BehaviorTraceInvalidArgumentException::invalidId($field);
            }
        }
        $this->actorId = HostId::toText($actorId);
        $this->entityId = HostId::toText($entityId);
        if (($this->cursorOccurredAt === null) !== ($this->cursorId === null)) {
            throw BehaviorTraceInvalidArgumentException::incompleteCursor();
        }
        foreach (['after' => $this->after, 'before' => $this->before, 'cursorOccurredAt' => $this->cursorOccurredAt] as $field => $date) {
            if ($date !== null && !DateTimeFormat::fitsStorage($date)) {
                throw BehaviorTraceInvalidArgumentException::dateOutOfRange($field);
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
            'after' => $this->after?->format(DateTimeFormat::SERIALIZED),
            'before' => $this->before?->format(DateTimeFormat::SERIALIZED),
            'actorType' => $this->actorType,
            'actorId' => $this->actorId,
            'entityType' => $this->entityType,
            'entityId' => $this->entityId,
            'action' => $this->action,
            'requestId' => $this->requestId,
            'correlationId' => $this->correlationId,
            'cursorOccurredAt' => $this->cursorOccurredAt?->format(DateTimeFormat::SERIALIZED),
            'cursorId' => $this->cursorId,
            'limit' => $this->limit,
        ];
    }
}
