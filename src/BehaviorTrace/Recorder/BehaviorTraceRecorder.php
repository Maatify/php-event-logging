<?php

declare(strict_types=1);

namespace Maatify\EventLogging\BehaviorTrace\Recorder;

use Maatify\EventLogging\Common\FailOpenReporter;
use Maatify\EventLogging\Common\TextLimiter;
use Maatify\EventLogging\BehaviorTrace\Command\RecordBehaviorTraceCommand;
use Maatify\EventLogging\BehaviorTrace\Contract\BehaviorTracePolicyInterface;
use Maatify\EventLogging\BehaviorTrace\Contract\BehaviorTraceWriterInterface;
use Maatify\EventLogging\BehaviorTrace\DTO\BehaviorTraceContextDTO;
use Maatify\EventLogging\BehaviorTrace\DTO\BehaviorTraceEventDTO;
use Maatify\EventLogging\BehaviorTrace\Enum\BehaviorTraceActorTypeInterface;
use Maatify\EventLogging\Common\MetadataSanitizer;
use Maatify\SharedCommon\Contracts\ClockInterface;
use Psr\Log\LoggerInterface;
use Ramsey\Uuid\Uuid;
use JsonException;
use Throwable;

class BehaviorTraceRecorder
{
    private readonly BehaviorTracePolicyInterface $policy;
    private readonly FailOpenReporter $reporter;

    public function __construct(
        private readonly BehaviorTraceWriterInterface $writer,
        private readonly ClockInterface $clock,
        ?LoggerInterface $fallbackLogger = null,
        ?BehaviorTracePolicyInterface $policy = null
    ) {
        $this->policy = $policy ?? new BehaviorTraceDefaultPolicy();
        $this->reporter = new FailOpenReporter($fallbackLogger);
    }

    /**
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
        ?array $metadata = null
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
                    metadata: $metadata
                ));
            } catch (Throwable $e) {
            $this->reporter->error('Behavior trace logging failed', [
                'exception' => $e->getMessage(),
            ]);
        }
    }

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
                        $json = json_encode($metadata, JSON_THROW_ON_ERROR);
                        if (!$this->policy->validateMetadataSize($json)) {
                            $this->reporter->warning('Behavior trace metadata exceeded limit. Dropping metadata.', [
                                    'action' => $action,
                                    'size' => strlen($json)
                                ]);
                            $metadata = ['error' => 'Metadata dropped due to size limit'];
                        }
                    } catch (JsonException $e) {
                        $this->reporter->warning('Behavior trace metadata JSON encoding failed.', [
                                'action' => $action,
                                'error' => $e->getMessage()
                            ]);
                        $metadata = ['error' => 'Metadata dropped due to encoding error'];
                    }
                }

                $context = new BehaviorTraceContextDTO(
                    actorType: $normalizedActorType,
                    actorId: $command->actorId,
                    correlationId: $correlationId,
                    requestId: $requestId,
                    routeName: $routeName,
                    ipAddress: $ipAddress,
                    userAgent: $userAgent,
                    occurredAt: $this->clock->now()
                );

                $dto = new BehaviorTraceEventDTO(
                    id: 0,
                    eventId: Uuid::uuid4()->toString(),
                    action: $action,
                    entityType: $entityType,
                    entityId: $command->entityId,
                    context: $context,
                    metadata: $metadata
                );

                try {
                    $this->writer->write($dto);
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
