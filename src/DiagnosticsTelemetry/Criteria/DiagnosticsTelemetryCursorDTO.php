<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DiagnosticsTelemetry\Criteria;

use DateTimeImmutable;
use Maatify\EventLogging\Common\DateTimeFormat;

final readonly class DiagnosticsTelemetryCursorDTO implements \JsonSerializable
{
    public function __construct(
        public DateTimeImmutable $lastOccurredAt,
        public int $lastId
    ) {
    }
    /**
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
