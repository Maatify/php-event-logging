<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DiagnosticsTelemetry\DTO;

use Maatify\EventLogging\DiagnosticsTelemetry\Enum\DiagnosticsTelemetrySeverityInterface;

/** One diagnostics telemetry event, used both to write it and to read it back. */
final readonly class DiagnosticsTelemetryEventDTO implements \JsonSerializable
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
        public string $eventKey,
        public DiagnosticsTelemetrySeverityInterface $severity,
        public DiagnosticsTelemetryContextDTO $context,
        public ?int $durationMs,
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
            'eventKey' => $this->eventKey,
            'severity' => $this->severity->value(),
            'context' => $this->context->jsonSerialize(),
            'durationMs' => $this->durationMs,
            'metadata' => $this->metadata,
        ];
    }

}
