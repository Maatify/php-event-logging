<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DeliveryOperations\DTO;

use DateTimeImmutable;
use Maatify\EventLogging\Common\DateTimeFormat;

/**
 * One delivery operation ready to store.
 *
 * The recorder normalized the text, limited it to the column sizes, and sanitized the metadata.
 */
final readonly class DeliveryOperationRecordDTO implements \JsonSerializable
{
    /**
     * @param string $eventId
     * @param string $channel
     * @param string $operationType
     * @param string|null $actorType
     * @param int|null $actorId
     * @param string|null $targetType
     * @param int|null $targetId
     * @param string $status
     * @param int $attemptNo
     * @param DateTimeImmutable|null $scheduledAt
     * @param DateTimeImmutable|null $completedAt
     * @param string|null $correlationId
     * @param string|null $requestId
     * @param string|null $provider
     * @param string|null $providerMessageId
     * @param string|null $errorCode
     * @param string|null $errorMessage
     * @param string $metadata JSON text that the recorder redacted and checked, ready to store.
     * @param DateTimeImmutable $occurredAt
     */
    public function __construct(
        public string $eventId,
        public string $channel,
        public string $operationType,
        public ?string $actorType,
        public ?int $actorId,
        public ?string $targetType,
        public ?int $targetId,
        public string $status,
        public int $attemptNo,
        public ?DateTimeImmutable $scheduledAt,
        public ?DateTimeImmutable $completedAt,
        public ?string $correlationId,
        public ?string $requestId,
        public ?string $provider,
        public ?string $providerMessageId,
        public ?string $errorCode,
        public ?string $errorMessage,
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
