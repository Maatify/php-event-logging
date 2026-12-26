<?php

declare(strict_types=1);

namespace Maatify\EventLogging\BehaviorTrace\Service;

use JsonException;
use Maatify\EventLogging\BehaviorTrace\Command\RecordBehaviorTraceCommand;
use Maatify\EventLogging\BehaviorTrace\DTO\BehaviorTraceRecordDTO;
use Maatify\EventLogging\BehaviorTrace\Enum\BehaviorTraceActorTypeInterface;
use Maatify\EventLogging\BehaviorTrace\Exception\BehaviorTraceInvalidArgumentException;
use Maatify\EventLogging\BehaviorTrace\Repository\BehaviorTraceWriterInterface;
use Maatify\EventLogging\Common\FailOpenReporter;
use Maatify\EventLogging\Common\MetadataEncoder;
use Maatify\EventLogging\Common\MetadataSanitizer;
use Maatify\EventLogging\Common\RequestContext;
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
    private FailOpenReporter $reporter;
    private RequestContext $requestContext;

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
     * Records one event from separate arguments. {@see RecordBehaviorTraceCommand} describes them.
     *
     * An invalid value is reported with its reason and the event is not stored. Nothing is thrown, except the
     * `TypeError` of PHP for an argument that does not have the declared type.
     *
     * @param array<mixed>|null $metadata
     */
    public function record(
        string $action,
        BehaviorTraceActorTypeInterface|string $actorType,
        int|string|null $actorId = null,
        ?string $entityType = null,
        int|string|null $entityId = null,
        ?array $metadata = null,
        ?string $correlationId = null,
        ?string $requestId = null,
        ?string $routeName = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): void {
        try {
            try {
                $command = new RecordBehaviorTraceCommand(
                    action: $action,
                    actorType: $actorType,
                    actorId: $actorId,
                    entityType: $entityType,
                    entityId: $entityId,
                    metadata: $metadata,
                    correlationId: $correlationId,
                    requestId: $requestId,
                    routeName: $routeName,
                    ipAddress: $ipAddress,
                    userAgent: $userAgent,
                );
            } catch (BehaviorTraceInvalidArgumentException $e) {
                // Only the constructor of the command can throw here, so the message holds no value of the event.
                $this->reporter->forEvent($requestId, $correlationId)->error('Behavior trace logging failed', $e, ['reason' => $e->getMessage()]);

                return;
            }

            $this->recordCommand($command);
        } catch (Throwable $e) {
            $this->reporter->forEvent($requestId, $correlationId)->error('Behavior trace logging failed', $e);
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
        $reporter = $this->reporter->forEvent($command->requestId, $command->correlationId);

        try {
            $action = TextLimiter::limit($command->action, 128);
            $entityType = TextLimiter::limitNullable($command->entityType, 64);
            $correlationId = TextLimiter::limitNullable($command->correlationId ?? $this->requestContext->correlationId, 36);
            $requestId = TextLimiter::limitNullable($command->requestId ?? $this->requestContext->requestId, 64);
            $routeName = TextLimiter::limitNullable($command->routeName ?? $this->requestContext->routeName, 255);
            $ipAddress = TextLimiter::limitNullable($command->ipAddress ?? $this->requestContext->ipAddress, 45);
            $userAgent = TextLimiter::limitNullable($command->userAgent ?? $this->requestContext->userAgent, 512);
            $normalizedActorType = $this->policy->normalizeActorType($command->actorType);
            $metadata = '{}';
            if ($command->metadata !== null && $command->metadata !== []) {
                try {
                    $metadata = MetadataEncoder::encode(MetadataSanitizer::sanitize($command->metadata));
                    if (!$this->policy->validateMetadataSize($metadata)) {
                        $reporter->warning('Behavior trace metadata exceeded limit. Dropping metadata.', [
                            'action' => $action,
                            'size' => strlen($metadata),
                        ]);
                        $metadata = '{"error":"Metadata dropped due to size limit"}';
                    }
                } catch (JsonException $e) {
                    $reporter->warning('Behavior trace metadata JSON encoding failed.', ['action' => $action], $e);
                    $metadata = '{"error":"Metadata dropped due to encoding error"}';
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
                $reporter->error('Behavior trace logging failed', $e, ['action' => $action]);
            }
        } catch (Throwable $e) {
            $reporter->error('Behavior trace logging failed', $e);
        }
    }
}
