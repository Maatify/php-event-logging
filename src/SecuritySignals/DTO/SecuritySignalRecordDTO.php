<?php

declare(strict_types=1);

namespace Maatify\EventLogging\SecuritySignals\DTO;

use DateTimeImmutable;
use Maatify\EventLogging\Common\DateTimeFormat;

/**
 * One security signal ready to store.
 *
 * The recorder normalized the text, limited it to the column sizes, and sanitized the metadata.
 */
final readonly class SecuritySignalRecordDTO implements \JsonSerializable
{
    /**
     * @param string $metadata JSON text that the recorder redacted and checked, ready to store.
     */
    public function __construct(
        public string $eventId,
        public string $actorType,
        public ?string $actorId,
        public string $signalType,
        public string $severity,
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
            'actorType' => $this->actorType,
            'actorId' => $this->actorId,
            'signalType' => $this->signalType,
            'severity' => $this->severity,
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
