<?php

declare(strict_types=1);

namespace Maatify\EventLogging\BehaviorTrace\Service;

use JsonException;
use Maatify\EventLogging\BehaviorTrace\Command\RecordBehaviorTraceCommand;
use Maatify\EventLogging\BehaviorTrace\DTO\BehaviorTraceRecordDTO;
use Maatify\EventLogging\BehaviorTrace\Enum\BehaviorTraceActorTypeInterface;
use Maatify\EventLogging\BehaviorTrace\Repository\BehaviorTraceWriterInterface;
use Maatify\EventLogging\Common\FailOpenReporter;
use Maatify\EventLogging\Common\MetadataEncoder;
use Maatify\EventLogging\Common\MetadataSanitizer;
use Maatify\EventLogging\Common\TextLimiter;
use Maatify\SharedCommon\Contracts\ClockInterface;
use Psr\Log\LoggerInterface;
use Ramsey\Uuid\Uuid;
use Throwable;

/**
 * Records behavior trace events and fails open.
 *
 * When an event cannot be stored, the call still returns normally. The reason goes only to the fallback logger.
 */
class BehaviorTraceRecorder
{
    private readonly BehaviorTracePolicyInterface $policy;
    private readonly FailOpenReporter $reporter;

    /**
     * @param LoggerInterface|null $fallbackLogger Receives failures and dropped data. Its own failures are ignored.
     * @param BehaviorTracePolicyInterface|null $policy Null uses the default policy.
     */
    public function __construct(
        private readonly BehaviorTraceWriterInterface $writer,
        private readonly ClockInterface $clock,
        ?LoggerInterface $fallbackLogger = null,
        ?BehaviorTracePolicyInterface $policy = null,
    ) {
        $this->policy = $policy ?? new BehaviorTraceDefaultPolicy();
        $this->reporter = new FailOpenReporter($fallbackLogger);
    }

    /**
     * Records one event from separate arguments. {@see RecordBehaviorTraceCommand} describes them.
     *
     * Never throws. An invalid value is reported and the event is not stored.
     *
     * @param array<mixed>|null $metadata
     */
    public function record(
        string $action,
        BehaviorTraceActorTypeInterface|string $actorType,
        ?int $actorId = null,
        ?string $entityType = null,
        ?int $entityId = null,
        ?string $correlationId = null,
        ?string $requestId = null,
        ?string $routeName = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
        ?array $metadata = null,
    ): void {
        try {
            $this->recordCommand(new RecordBehaviorTraceCommand(
                action: $action,
                actorType: $actorType,
                actorId: $actorId,
                entityType: $entityType,
                entityId: $entityId,
                correlationId: $correlationId,
                requestId: $requestId,
                routeName: $routeName,
                ipAddress: $ipAddress,
                userAgent: $userAgent,
                metadata: $metadata,
            ));
        } catch (Throwable $e) {
            $this->reporter->error('Behavior trace logging failed', [
                'exception' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Assigns the event ID and time, applies the policy, and stores the event. Never throws.
     *
     * Long text is cut to its column size and invalid UTF-8 is replaced; the actor type from the policy is stored as
     * given. Metadata values under sensitive array keys are redacted, but objects are not inspected. Metadata that is
     * too large or cannot be encoded is replaced with an error marker.
     */
    public function recordCommand(RecordBehaviorTraceCommand $command): void
    {
        try {
            $action = TextLimiter::limit($command->action, 128);
            $entityType = TextLimiter::limitNullable($command->entityType, 64);
            $correlationId = TextLimiter::limitNullable($command->correlationId, 36);
            $requestId = TextLimiter::limitNullable($command->requestId, 64);
            $routeName = TextLimiter::limitNullable($command->routeName, 255);
            $ipAddress = TextLimiter::limitNullable($command->ipAddress, 45);
            $userAgent = TextLimiter::limitNullable($command->userAgent, 512);
            $normalizedActorType = $this->policy->normalizeActorType($command->actorType);
            $metadata = $command->metadata === null
                ? null
                : MetadataSanitizer::sanitize($command->metadata);

            if ($metadata !== null) {
                try {
                    $metadata = MetadataEncoder::plain($metadata);
                    $json = MetadataEncoder::encode($metadata);
                    if (!$this->policy->validateMetadataSize($json)) {
                        $this->reporter->warning('Behavior trace metadata exceeded limit. Dropping metadata.', [
                            'action' => $action,
                            'size' => strlen($json),
                        ]);
                        $metadata = ['error' => 'Metadata dropped due to size limit'];
                    }
                } catch (JsonException $e) {
                    $this->reporter->warning('Behavior trace metadata JSON encoding failed.', [
                        'action' => $action,
                        'error' => $e->getMessage(),
                    ]);
                    $metadata = ['error' => 'Metadata dropped due to encoding error'];
                }
            }

            $occurredAt = $this->clock->now();
            $eventId = Uuid::uuid4()->toString();

            try {
                $this->writer->write(new BehaviorTraceRecordDTO(
                    eventId: $eventId,
                    action: $action,
                    entityType: $entityType,
                    entityId: $command->entityId,
                    actorType: $normalizedActorType->value(),
                    actorId: $command->actorId,
                    correlationId: $correlationId,
                    requestId: $requestId,
                    routeName: $routeName,
                    ipAddress: $ipAddress,
                    userAgent: $userAgent,
                    metadata: $metadata,
                    occurredAt: $occurredAt,
                ));
            } catch (Throwable $e) {
                $this->reporter->error('Behavior trace logging failed', [
                    'exception' => $e->getMessage(),
                    'action' => $action,
                ]);
            }
        } catch (Throwable $e) {
            $this->reporter->error('Behavior trace logging failed', [
                'exception' => $e->getMessage(),
            ]);
        }
    }
}
