<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DiagnosticsTelemetry\DTO;

use JsonSerializable;

/** How many events of a report have one event key, and how long they took. */
final readonly class DiagnosticsTelemetryEventKeyCountDTO implements JsonSerializable
{
    /**
     * @param int|null $averageDurationMs Rounded to whole milliseconds. Events without a duration are left out of it.
     *     Null when no event of this key has a duration.
     * @param int|null $longestDurationMs Null when no event of this key has a duration.
     */
    public function __construct(
        public string $value,
        public int $events,
        public ?int $averageDurationMs,
        public ?int $longestDurationMs,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'value' => $this->value,
            'events' => $this->events,
            'averageDurationMs' => $this->averageDurationMs,
            'longestDurationMs' => $this->longestDurationMs,
        ];
    }
}
