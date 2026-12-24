<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuditTrail\Recorder;

use Maatify\EventLogging\Common\FailOpenReporter;
use Maatify\EventLogging\Common\TextLimiter;
use Maatify\EventLogging\AuditTrail\Command\RecordAuditTrailCommand;
use Maatify\EventLogging\AuditTrail\Contract\AuditTrailLoggerInterface;
use Maatify\EventLogging\AuditTrail\Contract\AuditTrailPolicyInterface;
use Maatify\EventLogging\AuditTrail\DTO\AuditTrailRecordDTO;
use Maatify\EventLogging\AuditTrail\Enum\AuditTrailActorTypeEnum;
use Maatify\EventLogging\Common\MetadataSanitizer;
use Maatify\EventLogging\Common\UrlSanitizer;
use Maatify\SharedCommon\Contracts\ClockInterface;
use Psr\Log\LoggerInterface;
use Ramsey\Uuid\Uuid;
use JsonException;
use Throwable;

class AuditTrailRecorder
{
    private readonly AuditTrailPolicyInterface $policy;
    private readonly FailOpenReporter $reporter;

    public function __construct(
        private readonly AuditTrailLoggerInterface $logger,
        private readonly ClockInterface $clock,
        ?LoggerInterface $fallbackLogger = null,
        ?AuditTrailPolicyInterface $policy = null
    ) {
        $this->policy = $policy ?? new AuditTrailDefaultPolicy();
        $this->reporter = new FailOpenReporter($fallbackLogger);
    }

    /**
     * @param array<string, mixed>|null $metadata
     */
    public function record(
        string $eventKey,
        string|AuditTrailActorTypeEnum $actorType,
        ?int $actorId,
        string $entityType,
        ?int $entityId,
        ?string $subjectType = null,
        ?int $subjectId = null,
        ?array $metadata = null,
        ?string $referrerRouteName = null,
        ?string $referrerPath = null,
        ?string $referrerHost = null,
        ?string $correlationId = null,
        ?string $requestId = null,
        ?string $routeName = null,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): void {
        try {
                $this->recordCommand(new RecordAuditTrailCommand(
                    eventKey: $eventKey,
                    actorType: $actorType,
                    actorId: $actorId,
                    entityType: $entityType,
                    entityId: $entityId,
                    subjectType: $subjectType,
                    subjectId: $subjectId,
                    metadata: $metadata,
                    referrerRouteName: $referrerRouteName,
                    referrerPath: $referrerPath,
                    referrerHost: $referrerHost,
                    correlationId: $correlationId,
                    requestId: $requestId,
                    routeName: $routeName,
                    ipAddress: $ipAddress,
                    userAgent: $userAgent
                ));
            } catch (Throwable $e) {
            $this->reporter->error('AuditTrail logging failed', [
                'exception' => $e->getMessage(),
            ]);
        }
    }

    public function recordCommand(RecordAuditTrailCommand $command): void
    {
        try {
                $referrerPath = $command->referrerPath === null
                    ? null
                    : UrlSanitizer::sanitizePath($command->referrerPath);

                $normalizedActorType = $this->policy->normalizeActorType($command->actorType);
                $metadata = $command->metadata === null
                    ? null
                    : MetadataSanitizer::sanitize($command->metadata);

                if ($metadata !== null) {
                    try {
                        $json = json_encode($metadata, JSON_THROW_ON_ERROR);
                        if (!$this->policy->validateMetadataSize($json)) {
                            $this->reporter->warning('AuditTrail metadata exceeded limit. Dropping metadata.', [
                                    'event_key' => $command->eventKey,
                                    'size' => strlen($json),
                                ]);
                            $metadata = ['error' => 'Metadata dropped due to size limit'];
                        }
                    } catch (JsonException $e) {
                        $this->reporter->warning('AuditTrail metadata JSON encoding failed.', [
                                'event_key' => $command->eventKey,
                                'error' => $e->getMessage(),
                            ]);
                        $metadata = ['error' => 'Metadata dropped due to encoding error'];
                    }
                } else {
                    $metadata = [];
                }

                $recordDTO = new AuditTrailRecordDTO(
                    eventId: Uuid::uuid4()->toString(),
                    actorType: TextLimiter::limit($normalizedActorType, 32),
                    actorId: $command->actorId,
                    eventKey: TextLimiter::limit($command->eventKey, 255),
                    entityType: TextLimiter::limit($command->entityType, 64),
                    entityId: $command->entityId,
                    subjectType: TextLimiter::limitNullable($command->subjectType, 64),
                    subjectId: $command->subjectId,
                    referrerRouteName: TextLimiter::limitNullable($command->referrerRouteName, 255),
                    referrerPath: TextLimiter::limitNullable($referrerPath, 1024),
                    referrerHost: TextLimiter::limitNullable($command->referrerHost, 255),
                    correlationId: TextLimiter::limitNullable($command->correlationId, 36),
                    requestId: TextLimiter::limitNullable($command->requestId, 64),
                    routeName: TextLimiter::limitNullable($command->routeName, 255),
                    ipAddress: TextLimiter::limitNullable($command->ipAddress, 45),
                    userAgent: TextLimiter::limitNullable($command->userAgent, 512),
                    metadata: $metadata,
                    occurredAt: $this->clock->now()
                );

                try {
                    $this->logger->write($recordDTO);
                } catch (Throwable $e) {
                    $this->reporter->error('AuditTrail logging failed', [
                            'event_key' => $command->eventKey,
                            'exception' => $e->getMessage(),
                        ]);
                }
            } catch (Throwable $e) {
            $this->reporter->error('AuditTrail logging failed', [
                'exception' => $e->getMessage(),
            ]);
        }
    }
}
