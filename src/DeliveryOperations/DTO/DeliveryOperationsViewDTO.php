<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DeliveryOperations\DTO;

use Maatify\EventLogging\Common\DateTimeFormat;

/** One stored delivery operation. */
final readonly class DeliveryOperationsViewDTO implements \JsonSerializable
{
    /** @param array<mixed>|null $metadata Null when the stored value is not a JSON object or list. */
    public function __construct(
        public int $id,
        public string $eventId,
        public string $channel,
        public string $operationType,
        public ?string $actorType,
        public ?string $actorId,
        public ?string $targetType,
        public ?string $targetId,
        public string $status,
        public int $attemptNo,
        public ?\DateTimeImmutable $scheduledAt,
        public ?\DateTimeImmutable $completedAt,
        public ?string $correlationId,
        public ?string $requestId,
        public ?string $provider,
        public ?string $providerMessageId,
        public ?string $errorCode,
        public ?string $errorMessage,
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
            'channel' => $this->channel,
            'operationType' => $this->operationType,
            'actorType' => $this->actorType,
            'actorId' => $this->actorId,
            'targetType' => $this->targetType,
            'targetId' => $this->targetId,
            'status' => $this->status,
            'attemptNo' => $this->attemptNo,
            'scheduledAt' => $this->scheduledAt?->format(DateTimeFormat::SERIALIZED),
            'completedAt' => $this->completedAt?->format(DateTimeFormat::SERIALIZED),
            'correlationId' => $this->correlationId,
            'requestId' => $this->requestId,
            'provider' => $this->provider,
            'providerMessageId' => $this->providerMessageId,
            'errorCode' => $this->errorCode,
            'errorMessage' => $this->errorMessage,
            'metadata' => $this->metadata,
            'occurredAt' => $this->occurredAt->format(DateTimeFormat::SERIALIZED),
        ];
    }
}
