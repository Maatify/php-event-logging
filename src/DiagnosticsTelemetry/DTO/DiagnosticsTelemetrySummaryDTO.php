<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DiagnosticsTelemetry\DTO;

use JsonSerializable;
use Maatify\EventLogging\Common\DTO\ValueCountDTO;

/** Totals of the matching diagnostics telemetry events and their most frequent values. Each list starts with the highest count. */
final readonly class DiagnosticsTelemetrySummaryDTO implements JsonSerializable
{
    /**
     * @param int $events All matching events.
     * @param int $actors Different actors of these events. Actors of one type without an ID count as one.
     * @param list<DiagnosticsTelemetryEventKeyCountDTO> $topEventKeys
     * @param list<ValueCountDTO> $topSeverities
     * @param list<ValueCountDTO> $topRouteNames The events without a route name have the value null.
     */
    public function __construct(
        public int $events,
        public int $actors,
        public array $topEventKeys,
        public array $topSeverities,
        public array $topRouteNames,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'events' => $this->events,
            'actors' => $this->actors,
            'topEventKeys' => $this->topEventKeys,
            'topSeverities' => $this->topSeverities,
            'topRouteNames' => $this->topRouteNames,
        ];
    }
}
