<?php

declare(strict_types=1);

namespace Maatify\EventLogging\BehaviorTrace\DTO;

use DateTimeImmutable;
use Maatify\EventLogging\Common\DateTimeFormat;

/**
 * One behavior trace event ready to store.
 *
 * The recorder applied the policy, limited the other text to the column sizes, and sanitized the metadata.
 */
final readonly class BehaviorTraceRecordDTO implements \JsonSerializable
{
    /**
     * @param string $eventId UUID that the recorder assigned.
     * @param string $metadata JSON text that the recorder redacted and checked, ready to store.
     */
    public function __construct(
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
