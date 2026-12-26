<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuditTrail\DTO;

use DateTimeImmutable;
use Maatify\EventLogging\Common\DateTimeFormat;

/** One stored audit trail event. */
final readonly class AuditTrailViewDTO implements \JsonSerializable
{
    /** @param array<mixed>|null $metadata Null when the stored value is not a JSON object or list. */
    public function __construct(
        public int $id,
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
        public ?array $metadata,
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
            'id' => $this->id,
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
