<?php

declare(strict_types=1);

namespace Maatify\EventLogging\BehaviorTrace\DTO;

/** One behavior trace event, used both to write it and to read it back. */
final readonly class BehaviorTraceEventDTO implements \JsonSerializable
{
    /**
     * @param int $id Database ID; 0 before the event is stored.
     * @param string $eventId UUID that the recorder assigned.
     * @param array<mixed>|null $metadata Null when none was given, or when the stored value is not a JSON object or
     *     list.
     */
    public function __construct(
        public int $id,
        public string $eventId,
        public string $action,
        public ?string $entityType,
        public ?int $entityId,
        public BehaviorTraceContextDTO $context,
        public ?array $metadata,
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
            'context' => $this->context->jsonSerialize(),
            'metadata' => $this->metadata,
        ];
    }

}
