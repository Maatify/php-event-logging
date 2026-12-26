<?php

declare(strict_types=1);

namespace Maatify\EventLogging\BehaviorTrace\DTO;

use DateTimeImmutable;
use Maatify\EventLogging\Common\DateTimeFormat;

/** One stored behavior trace event. The actor type is returned as stored. */
final readonly class BehaviorTraceViewDTO implements \JsonSerializable
{
    /** @param array<mixed>|null $metadata Null when the stored value is not a JSON object or list. */
    public function __construct(
        public int $id,
        public string $eventId,
        public string $action,
        public ?string $entityType,
        public ?string $entityId,
        public string $actorType,
        public ?string $actorId,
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
            'action' => $this->action,
            'entityType' => $this->entityType,
            'entityId' => $this->entityId,
            'actorType' => $this->actorType,
            'actorId' => $this->actorId,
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
