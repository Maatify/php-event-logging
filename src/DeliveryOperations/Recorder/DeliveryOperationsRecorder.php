<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DeliveryOperations\Recorder;

use Maatify\EventLogging\Common\FailOpenReporter;
use Maatify\EventLogging\Common\TextLimiter;
use BackedEnum;
use Maatify\EventLogging\DeliveryOperations\Command\RecordDeliveryOperationCommand;
use Maatify\EventLogging\Common\MetadataSanitizer;
use Maatify\SharedCommon\Contracts\ClockInterface;
use UnitEnum;
use DateTimeImmutable;
use Maatify\EventLogging\DeliveryOperations\Contract\DeliveryOperationsLoggerInterface;
use Maatify\EventLogging\DeliveryOperations\Contract\DeliveryOperationsPolicyInterface;
use Maatify\EventLogging\DeliveryOperations\DTO\DeliveryOperationRecordDTO;
use Maatify\EventLogging\DeliveryOperations\Enum\DeliveryActorTypeInterface;
use Maatify\EventLogging\DeliveryOperations\Enum\DeliveryChannelEnum;
use Maatify\EventLogging\DeliveryOperations\Enum\DeliveryOperationTypeEnum;
use Maatify\EventLogging\DeliveryOperations\Enum\DeliveryStatusEnum;
use Psr\Log\LoggerInterface;
use Ramsey\Uuid\Uuid;
use Throwable;
use JsonException;

class DeliveryOperationsRecorder
{
    /** Characters that always fit the 65,535-byte `TEXT` column, at four bytes per character. */
    private const int MAX_ERROR_MESSAGE_LENGTH = 16383;

    private readonly DeliveryOperationsPolicyInterface $policy;
    private readonly FailOpenReporter $reporter;

    public function __construct(
        private readonly DeliveryOperationsLoggerInterface $writer,
        private readonly ClockInterface $clock,
        ?LoggerInterface $fallbackLogger = null,
        ?DeliveryOperationsPolicyInterface $policy = null
    ) {
        $this->policy = $policy ?? new DeliveryOperationsDefaultPolicy();
        $this->reporter = new FailOpenReporter($fallbackLogger);
    }

    /**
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
        ?array $metadata = null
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
                    metadata: $metadata
                ));
            } catch (Throwable $e) {
            $this->reporter->error('DeliveryOperations logging failed', [
                'exception' => $e->getMessage(),
            ]);
        }
    }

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
                    $json = json_encode($metadata, JSON_THROW_ON_ERROR);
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
                occurredAt: $this->clock->now()
            );

            $this->writer->log($dto);
        } catch (Throwable $e) {
            $this->reporter->error('DeliveryOperations logging failed', [
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
        }
    }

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
