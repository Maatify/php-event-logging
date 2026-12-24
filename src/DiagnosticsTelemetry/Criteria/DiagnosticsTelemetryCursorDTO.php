<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DiagnosticsTelemetry\Criteria;

use DateTimeImmutable;
use Maatify\EventLogging\Common\DateTimeFormat;

/** Position of the last event that `read()` returned. The next read continues after it. */
final readonly class DiagnosticsTelemetryCursorDTO implements \JsonSerializable
{
    public function __construct(
        public DateTimeImmutable $lastOccurredAt,
        public int $lastId,
    ) {}
    /**
     * Dates use ISO 8601 with microseconds and offset.
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): mixed
    {
        return [
            'lastOccurredAt' => $this->lastOccurredAt->format(DateTimeFormat::SERIALIZED),
            'lastId' => $this->lastId,
        ];
    }

}
