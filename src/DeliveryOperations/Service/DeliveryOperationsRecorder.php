<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DeliveryOperations\Service;

use BackedEnum;
use DateTimeImmutable;
use JsonException;
use Maatify\EventLogging\Common\FailOpenReporter;
use Maatify\EventLogging\Common\MetadataEncoder;
use Maatify\EventLogging\Common\MetadataSanitizer;
use Maatify\EventLogging\Common\RequestContext;
use Maatify\EventLogging\Common\TextLimiter;
use Maatify\EventLogging\DeliveryOperations\Command\RecordDeliveryOperationCommand;
use Maatify\EventLogging\DeliveryOperations\DTO\DeliveryOperationRecordDTO;
use Maatify\EventLogging\DeliveryOperations\Enum\DeliveryActorTypeInterface;
use Maatify\EventLogging\DeliveryOperations\Enum\DeliveryChannelEnum;
use Maatify\EventLogging\DeliveryOperations\Enum\DeliveryOperationTypeEnum;
use Maatify\EventLogging\DeliveryOperations\Enum\DeliveryStatusEnum;
use Maatify\EventLogging\DeliveryOperations\Exception\DeliveryOperationsInvalidArgumentException;
use Maatify\EventLogging\DeliveryOperations\Repository\DeliveryOperationsWriterInterface;
use Maatify\SharedCommon\Contracts\ClockInterface;
use Psr\Log\LoggerInterface;
use Ramsey\Uuid\Uuid;
use Throwable;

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
    private FailOpenReporter $reporter;
    private RequestContext $requestContext;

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
        $this->requestContext = new RequestContext();
    }

    /**
     * Returns a copy of this recorder that adds the request data to its events. This recorder does not change.
     *
     * An event keeps every value that it has itself, and gets the others from the context. The copy replaces a context
     * that this recorder already has.
     */
    public function withRequestContext(RequestContext $context): static
    {
        $recorder = clone $this;
        $recorder->requestContext = $context;
        $recorder->reporter = $this->reporter->withIdentifiers($context->requestId, $context->correlationId);

        return $recorder;
    }

    /**
     * Records one event from separate arguments. {@see RecordDeliveryOperationCommand} describes them.
     *
     * An invalid value is reported with its reason and the event is not stored. Nothing is thrown, except the
     * `TypeError` of PHP for an argument that does not have the declared type.
     *
     * @param array<mixed>|null $metadata
     */
    public function record(
        DeliveryChannelEnum|string $channel,
        DeliveryOperationTypeEnum|string $operationType,
        DeliveryStatusEnum|string $status,
        int $attemptNo = 0,
        DeliveryActorTypeInterface|string|null $actorType = null,
        int|string|null $actorId = null,
        ?string $targetType = null,
        int|string|null $targetId = null,
        ?array $metadata = null,
        ?string $correlationId = null,
        ?string $requestId = null,
        ?DateTimeImmutable $scheduledAt = null,
        ?DateTimeImmutable $completedAt = null,
        ?string $provider = null,
        ?string $providerMessageId = null,
        ?string $errorCode = null,
        ?string $errorMessage = null,
    ): void {
        try {
            try {
                $command = new RecordDeliveryOperationCommand(
                    channel: $channel,
                    operationType: $operationType,
                    status: $status,
                    attemptNo: $attemptNo,
                    actorType: $actorType,
                    actorId: $actorId,
                    targetType: $targetType,
                    targetId: $targetId,
                    metadata: $metadata,
                    correlationId: $correlationId,
                    requestId: $requestId,
                    scheduledAt: $scheduledAt,
                    completedAt: $completedAt,
                    provider: $provider,
                    providerMessageId: $providerMessageId,
                    errorCode: $errorCode,
                    errorMessage: $errorMessage,
                );
            } catch (DeliveryOperationsInvalidArgumentException $e) {
                // Only the constructor of the command can throw here, so the message holds no value of the event.
                $this->reporter->forEvent($requestId, $correlationId)->error('DeliveryOperations logging failed', $e, ['reason' => $e->getMessage()]);

                return;
            }

            $this->recordCommand($command);
        } catch (Throwable $e) {
            $this->reporter->forEvent($requestId, $correlationId)->error('DeliveryOperations logging failed', $e);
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
        $reporter = $this->reporter->forEvent($command->requestId, $command->correlationId);

        try {
            $channelStr = $this->text($command->channel);
            $operationTypeStr = $this->text($command->operationType);
            $statusStr = $this->text($command->status);

            $normalizedActorType = null;
            if ($command->actorType !== null) {
                $normalizedActorType = TextLimiter::limit($this->policy->normalizeActorType($command->actorType), 32);
                $normalizedActorType = $normalizedActorType === '' ? null : $normalizedActorType;
            }

            $channelStr = TextLimiter::limit($channelStr, 32);
            $operationTypeStr = TextLimiter::limit($operationTypeStr, 64);
            $statusStr = TextLimiter::limit($statusStr, 32);
            $targetType = TextLimiter::limitNullable($command->targetType, 64);
            $correlationId = TextLimiter::limitNullable($command->correlationId ?? $this->requestContext->correlationId, 36);
            $requestId = TextLimiter::limitNullable($command->requestId ?? $this->requestContext->requestId, 64);
            $provider = TextLimiter::limitNullable($command->provider, 64);
            $providerMessageId = TextLimiter::limitNullable($command->providerMessageId, 128);
            $errorCode = TextLimiter::limitNullable($command->errorCode, 64);
            $metadata = '{}';
            if ($command->metadata !== null && $command->metadata !== []) {
                try {
                    $metadata = MetadataEncoder::encode(MetadataSanitizer::sanitize($command->metadata));
                    if (!$this->policy->validateMetadataSize($metadata)) {
                        $reporter->warning('DeliveryOperations metadata too large', ['size' => strlen($metadata)]);
                        $metadata = '{"error":"Metadata dropped: too large"}';
                    }
                } catch (JsonException $e) {
                    $reporter->warning('DeliveryOperations metadata encoding failed', [], $e);
                    $metadata = '{"error":"Metadata dropped: encoding error"}';
                }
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
            $reporter->error('DeliveryOperations logging failed', $e);
        }
    }

    /** Returns the backing value of an enum, or the text itself. */
    private function text(BackedEnum|string $value): string
    {
        return is_string($value) ? $value : (string) $value->value;
    }
}
