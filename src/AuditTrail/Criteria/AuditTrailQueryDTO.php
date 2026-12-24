<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuditTrail\Criteria;

use DateTimeImmutable;
use Maatify\EventLogging\Common\DateTimeFormat;
use Maatify\EventLogging\AuditTrail\Exception\AuditTrailInvalidArgumentException;

final readonly class AuditTrailQueryDTO implements \JsonSerializable
{
    /**
     * @param int $limit Page size; the MySQL adapter raises values below 1 to 1.
     *
     * @throws AuditTrailInvalidArgumentException When only one of the two cursor values is given.
     */
    public function __construct(
        public ?string $actorType = null,
        public ?int $actorId = null,
        public ?string $eventKey = null,
        public ?string $entityType = null,
        public ?int $entityId = null,
        public ?string $subjectType = null,
        public ?int $subjectId = null,
        public ?string $requestId = null,
        public ?string $correlationId = null,
        public ?DateTimeImmutable $after = null,
        public ?DateTimeImmutable $before = null,
        public ?DateTimeImmutable $cursorOccurredAt = null,
        public ?int $cursorId = null,
        public int $limit = 50,
    ) {
        if (($this->cursorOccurredAt === null) !== ($this->cursorId === null)) {
            throw AuditTrailInvalidArgumentException::incompleteCursor();
        }
    }

    /**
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
