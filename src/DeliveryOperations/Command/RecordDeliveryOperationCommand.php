<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DeliveryOperations\Command;

use DateTimeImmutable;
use Maatify\EventLogging\Common\HostId;
use Maatify\EventLogging\DeliveryOperations\Enum\DeliveryActorTypeInterface;
use Maatify\EventLogging\DeliveryOperations\Enum\DeliveryChannelEnum;
use Maatify\EventLogging\DeliveryOperations\Enum\DeliveryOperationTypeEnum;
use Maatify\EventLogging\DeliveryOperations\Enum\DeliveryStatusEnum;
use Maatify\EventLogging\DeliveryOperations\Exception\DeliveryOperationsInvalidArgumentException;

/**
 * One delivery operation to record, as the host supplies it.
 *
 * Delivery operations follow asynchronous work, such as notifications, jobs and webhooks, through its states. The
 * recorder shortens long text, redacts metadata under sensitive array keys, and adds the event ID and time.
 *
 * An ID of the host is an integer from 1, or text of 1 to 64 visible ASCII characters. It is held as text.
 */
final readonly class RecordDeliveryOperationCommand
{
    public ?string $actorId;
    public ?string $targetId;

    /**
     * @param int $attemptNo Number of this attempt; 0 when nothing was attempted yet. An event with a number above
     *     4,294,967,295 is not stored.
     * @param DateTimeImmutable|null $scheduledAt When the work is due. An event with a date that MySQL cannot store, such as
     *     one after the year 9999, is not stored.
     * @param DateTimeImmutable|null $completedAt When the work ended, with the same limit as `$scheduledAt`.
     * @param string|null $provider External service that delivers, and its own identifier in `$providerMessageId`.
     * @param array<mixed>|null $metadata Extra details. Must not contain secrets; redaction finds them only by array
     *     key, not in other values or objects.
     * @throws DeliveryOperationsInvalidArgumentException When the channel, operation type or status is blank, an ID
     *     is not valid, or the attempt number is negative.
     */
    public function __construct(
        public DeliveryChannelEnum|string $channel,
        public DeliveryOperationTypeEnum|string $operationType,
        public DeliveryStatusEnum|string $status,
        public int $attemptNo = 0,
        public DeliveryActorTypeInterface|string|null $actorType = null,
        int|string|null $actorId = null,
        public ?string $targetType = null,
        int|string|null $targetId = null,
        public ?DateTimeImmutable $scheduledAt = null,
        public ?DateTimeImmutable $completedAt = null,
        public ?string $correlationId = null,
        public ?string $requestId = null,
        public ?string $provider = null,
        public ?string $providerMessageId = null,
        public ?string $errorCode = null,
        public ?string $errorMessage = null,
        public ?array $metadata = null,
    ) {
        if (is_string($this->channel) && trim($this->channel) === '') {
            throw new DeliveryOperationsInvalidArgumentException('Delivery operation channel must not be empty.');
        }
        if (is_string($this->operationType) && trim($this->operationType) === '') {
            throw new DeliveryOperationsInvalidArgumentException('Delivery operation type must not be empty.');
        }
        if (is_string($this->status) && trim($this->status) === '') {
            throw new DeliveryOperationsInvalidArgumentException('Delivery operation status must not be empty.');
        }
        if ($this->attemptNo < 0) {
            throw new DeliveryOperationsInvalidArgumentException('Delivery operation attempt number must be zero or greater.');
        }
        foreach (['actorId' => $actorId, 'targetId' => $targetId] as $field => $value) {
            if ($value !== null && ! HostId::isValid($value)) {
                throw new DeliveryOperationsInvalidArgumentException(sprintf('Delivery operation %s %s', $field, HostId::RULE));
            }
        }
        $this->actorId = HostId::toText($actorId);
        $this->targetId = HostId::toText($targetId);
    }
}
