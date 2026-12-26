<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DiagnosticsTelemetry\DTO;

use DateTimeImmutable;
use Maatify\EventLogging\Common\DateTimeFormat;

/** One stored diagnostics telemetry event. The actor type and severity are returned as stored. */
final readonly class DiagnosticsTelemetryViewDTO implements \JsonSerializable
{
    /** @param array<mixed>|null $metadata Null when the stored value is not a JSON object or list. */
    public function __construct(
        public int $id,
        public string $eventId,
        public string $eventKey,
        public string $severity,
        public string $actorType,
        public ?string $actorId,
        public ?string $correlationId,
        public ?string $requestId,
        public ?string $routeName,
        public ?string $ipAddress,
        public ?string $userAgent,
        public ?int $durationMs,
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
            'eventKey' => $this->eventKey,
            'severity' => $this->severity,
            'actorType' => $this->actorType,
            'actorId' => $this->actorId,
            'correlationId' => $this->correlationId,
            'requestId' => $this->requestId,
            'routeName' => $this->routeName,
            'ipAddress' => $this->ipAddress,
            'userAgent' => $this->userAgent,
            'durationMs' => $this->durationMs,
            'metadata' => $this->metadata,
            'occurredAt' => $this->occurredAt->format(DateTimeFormat::SERIALIZED),
        ];
    }
}
