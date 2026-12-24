<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DiagnosticsTelemetry\Criteria;

use Maatify\EventLogging\DiagnosticsTelemetry\Exception\DiagnosticsTelemetryInvalidArgumentException;
use Maatify\EventLogging\Common\DateTimeFormat;

final readonly class DiagnosticsTelemetryQueryDTO implements \JsonSerializable
{
    /**
     * @param int $limit Page size; the MySQL adapter raises values below 1 to 1.
     *
     * @throws DiagnosticsTelemetryInvalidArgumentException When only one of the two cursor values is given.
     */
    public function __construct(
        public ?\DateTimeImmutable $after = null,
        public ?\DateTimeImmutable $before = null,
        public ?string $actorType = null,
        public ?int $actorId = null,
        public ?string $eventKey = null,
        public ?string $severity = null,
        public ?string $requestId = null,
        public ?string $correlationId = null,
        public ?\DateTimeImmutable $cursorOccurredAt = null,
        public ?int $cursorId = null,
        public int $limit = 50,
    ) {
        if (($this->cursorOccurredAt === null) !== ($this->cursorId === null)) {
            throw DiagnosticsTelemetryInvalidArgumentException::incompleteCursor();
        }
    }


    /** @return array<string, mixed> */
    public function jsonSerialize(): mixed
    {
        return [
            'after' => $this->after?->format(DateTimeFormat::SERIALIZED),
            'before' => $this->before?->format(DateTimeFormat::SERIALIZED),
            'actorType' => $this->actorType,
            'actorId' => $this->actorId,
            'eventKey' => $this->eventKey,
            'severity' => $this->severity,
            'requestId' => $this->requestId,
            'correlationId' => $this->correlationId,
            'cursorOccurredAt' => $this->cursorOccurredAt?->format(DateTimeFormat::SERIALIZED),
            'cursorId' => $this->cursorId,
            'limit' => $this->limit,
        ];
    }
}
