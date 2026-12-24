<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DeliveryOperations\Service;

use BackedEnum;
use DateTimeImmutable;
use JsonException;
use Maatify\EventLogging\Common\FailOpenReporter;
use Maatify\EventLogging\Common\MetadataEncoder;
use Maatify\EventLogging\Common\MetadataSanitizer;
use Maatify\EventLogging\Common\TextLimiter;
use Maatify\EventLogging\DeliveryOperations\Command\RecordDeliveryOperationCommand;
use Maatify\EventLogging\DeliveryOperations\DTO\DeliveryOperationRecordDTO;
use Maatify\EventLogging\DeliveryOperations\Enum\DeliveryActorTypeInterface;
use Maatify\EventLogging\DeliveryOperations\Enum\DeliveryChannelEnum;
use Maatify\EventLogging\DeliveryOperations\Enum\DeliveryOperationTypeEnum;
use Maatify\EventLogging\DeliveryOperations\Enum\DeliveryStatusEnum;
use Maatify\EventLogging\DeliveryOperations\Repository\DeliveryOperationsWriterInterface;
use Maatify\SharedCommon\Contracts\ClockInterface;
use Psr\Log\LoggerInterface;
use Ramsey\Uuid\Uuid;
use Throwable;
use UnitEnum;

/**
 * Records delivery operations and fails open.
 *
 * When an event cannot be stored, the call still returns normally. The reason goes only to the fallback logger.
 */
class DeliveryOperationsRecorder
{
    /** Characters that always fit the 65,535-byte `TEXT` column, at four bytes per character. */
    private const int MAX_ERROR_MESSAGE_LENGTH = 16383;

    private readonly DeliveryOperationsPolicyInterface $policy;
    private readonly FailOpenReporter $reporter;

    /**
     * @param LoggerInterface|null $fallbackLogger Receives failures and dropped data. Its own failures are ignored.
     * @param DeliveryOperationsPolicyInterface|null $policy Null uses the default policy.
     */
    public function __construct(
        private readonly DeliveryOperationsWriterInterface $writer,
        private readonly ClockInterface $clock,
        ?LoggerInterface $fallbackLogger = null,
        ?DeliveryOperationsPolicyInterface $policy = null,
    ) {
        $this->policy = $policy ?? new DeliveryOperationsDefaultPolicy();
        $this->reporter = new FailOpenReporter($fallbackLogger);
    }

    /**
     * Records one event from separate arguments. {@see RecordDeliveryOperationCommand} describes them.
     *
     * Never throws. An invalid value is reported and the event is not stored.
     *
     * @param array<mixed>|null $metadata
     */
    public function record(
        DeliveryChannelEnum|string $channel,
        DeliveryOperationTypeEnum|string $operationType,
        DeliveryStatusEnum|string $status,
        int $attemptNo = 0,
        DeliveryActorTypeInterface|string|null $actorType = null,
        ?int $actorId = null,
        ?string $targetType = null,
        ?int $targetId = null,
        ?DateTimeImmutable $scheduledAt = null,
        ?DateTimeImmutable $completedAt = null,
        ?string $correlationId = null,
        ?string $requestId = null,
        ?string $provider = null,
        ?string $providerMessageId = null,
        ?string $errorCode = null,
        ?string $errorMessage = null,
        ?array $metadata = null,
    ): void {
        try {
            $this->recordCommand(new RecordDeliveryOperationCommand(
                channel: $channel,
                operationType: $operationType,
                status: $status,
                attemptNo: $attemptNo,
                actorType: $actorType,
                actorId: $actorId,
                targetType: $targetType,
                targetId: $targetId,
                scheduledAt: $scheduledAt,
                completedAt: $completedAt,
                correlationId: $correlationId,
                requestId: $requestId,
                provider: $provider,
                providerMessageId: $providerMessageId,
                errorCode: $errorCode,
                errorMessage: $errorMessage,
                metadata: $metadata,
            ));
        } catch (Throwable $e) {
            $this->reporter->error('DeliveryOperations logging failed', [
                'exception' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Assigns the event ID and time, applies the policy, and stores the event. Never throws.
     *
     * Long text is cut to its column size and invalid UTF-8 is replaced. Metadata values under sensitive array keys
     * are redacted, but objects are not inspected. Metadata that is too large or cannot be encoded is replaced with
     * an error marker. An empty actor type is recorded as no actor type.
     */
    public function recordCommand(RecordDeliveryOperationCommand $command): void
    {
        try {
            $channelStr = $this->enumToString($command->channel);
            $operationTypeStr = $this->enumToString($command->operationType);
            $statusStr = $this->enumToString($command->status);

            $normalizedActorType = null;
            if ($command->actorType !== null) {
                $normalizedActorType = TextLimiter::limit($this->policy->normalizeActorType($command->actorType), 32);
                $normalizedActorType = $normalizedActorType === '' ? null : $normalizedActorType;
            }

            $channelStr = TextLimiter::limit($channelStr, 32);
            $operationTypeStr = TextLimiter::limit($operationTypeStr, 64);
            $statusStr = TextLimiter::limit($statusStr, 32);
            $targetType = TextLimiter::limitNullable($command->targetType, 64);
            $correlationId = TextLimiter::limitNullable($command->correlationId, 36);
            $requestId = TextLimiter::limitNullable($command->requestId, 64);
            $provider = TextLimiter::limitNullable($command->provider, 64);
            $providerMessageId = TextLimiter::limitNullable($command->providerMessageId, 128);
            $errorCode = TextLimiter::limitNullable($command->errorCode, 64);
            $metadata = $command->metadata === null
                ? null
                : MetadataSanitizer::sanitize($command->metadata);

            if ($metadata !== null) {
                try {
                    $metadata = MetadataEncoder::plain($metadata);
                    $json = MetadataEncoder::encode($metadata);
                    if (!$this->policy->validateMetadataSize($json)) {
                        $this->reporter->warning('DeliveryOperations metadata too large', ['size' => strlen($json)]);
                        $metadata = ['error' => 'Metadata dropped: too large'];
                    }
                } catch (JsonException $e) {
                    $this->reporter->warning('DeliveryOperations metadata encoding failed', ['error' => $e->getMessage()]);
                    $metadata = ['error' => 'Metadata dropped: encoding error'];
                }
            } else {
                $metadata = [];
            }

            $dto = new DeliveryOperationRecordDTO(
                eventId: Uuid::uuid4()->toString(),
                channel: $channelStr,
                operationType: $operationTypeStr,
                actorType: $normalizedActorType,
                actorId: $command->actorId,
                targetType: $targetType,
                targetId: $command->targetId,
                status: $statusStr,
                attemptNo: $command->attemptNo,
                scheduledAt: $command->scheduledAt,
                completedAt: $command->completedAt,
                correlationId: $correlationId,
                requestId: $requestId,
                provider: $provider,
                providerMessageId: $providerMessageId,
                errorCode: $errorCode,
                errorMessage: TextLimiter::limitNullable($command->errorMessage, self::MAX_ERROR_MESSAGE_LENGTH),
                metadata: $metadata,
                occurredAt: $this->clock->now(),
            );

            $this->writer->write($dto);
        } catch (Throwable $e) {
            $this->reporter->error('DeliveryOperations logging failed', [
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
        }
    }

    /** Returns the backing value of an enum, or the text itself. */
    private function enumToString(mixed $value): string
    {
        if ($value instanceof BackedEnum) {
            return (string) $value->value;
        }
        if ($value instanceof UnitEnum) {
            return $value->name;
        }
        if (is_object($value) && method_exists($value, 'value')) {
            /** @var mixed $val */
            $val = $value->value();
            if (is_string($val) || is_int($val)) {
                return (string) $val;
            }
        }

        if (is_string($value) || is_int($value)) {
            return (string) $value;
        }

        return '';
    }
}
