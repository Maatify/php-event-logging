<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuditTrail\DTO;

use DateTimeImmutable;
use Maatify\EventLogging\Common\DateTimeFormat;

/**
 * One audit trail event ready to store.
 *
 * The recorder normalized the text, limited it to the column sizes, and sanitized the metadata.
 */
final readonly class AuditTrailRecordDTO implements \JsonSerializable
{
    /**
     * @param string $metadata JSON text that the recorder redacted and checked, ready to store.
     */
    public function __construct(
        public string $eventId,
        public string $actorType,
        public ?string $actorId,
        public string $eventKey,
        public string $entityType,
        public ?string $entityId,
        public ?string $subjectType,
        public ?string $subjectId,
        public ?string $referrerRouteName,
        public ?string $referrerPath,
        public ?string $referrerHost,
        public ?string $correlationId,
        public ?string $requestId,
        public ?string $routeName,
        public ?string $ipAddress,
        public ?string $userAgent,
        public string $metadata,
        public DateTimeImmutable $occurredAt,
    ) {}
    /**
     * Dates use ISO 8601 with microseconds and offset.
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): mixed
    {
        return [
            'eventId' => $this->eventId,
            'actorType' => $this->actorType,
            'actorId' => $this->actorId,
            'eventKey' => $this->eventKey,
            'entityType' => $this->entityType,
            'entityId' => $this->entityId,
            'subjectType' => $this->subjectType,
            'subjectId' => $this->subjectId,
            'referrerRouteName' => $this->referrerRouteName,
            'referrerPath' => $this->referrerPath,
            'referrerHost' => $this->referrerHost,
            'correlationId' => $this->correlationId,
            'requestId' => $this->requestId,
            'routeName' => $this->routeName,
            'ipAddress' => $this->ipAddress,
            'userAgent' => $this->userAgent,
            'metadata' => $this->metadata,
            'occurredAt' => $this->occurredAt->format(DateTimeFormat::SERIALIZED),
        ];
    }

}
