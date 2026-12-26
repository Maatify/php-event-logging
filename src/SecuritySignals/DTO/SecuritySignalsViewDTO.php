<?php

declare(strict_types=1);

namespace Maatify\EventLogging\SecuritySignals\DTO;

use Maatify\EventLogging\Common\DateTimeFormat;

/** One stored security signal. */
final readonly class SecuritySignalsViewDTO implements \JsonSerializable
{
    /** @param array<mixed>|null $metadata Null when the stored value is not a JSON object or list. */
    public function __construct(
        public int $id,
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
        public ?array $metadata,
        public \DateTimeImmutable $occurredAt,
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
