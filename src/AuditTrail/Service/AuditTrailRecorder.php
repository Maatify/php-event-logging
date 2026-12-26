<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuditTrail\Service;

use JsonException;
use Maatify\EventLogging\AuditTrail\Command\RecordAuditTrailCommand;
use Maatify\EventLogging\AuditTrail\DTO\AuditTrailRecordDTO;
use Maatify\EventLogging\AuditTrail\Enum\AuditTrailActorTypeEnum;
use Maatify\EventLogging\AuditTrail\Exception\AuditTrailInvalidArgumentException;
use Maatify\EventLogging\AuditTrail\Repository\AuditTrailWriterInterface;
use Maatify\EventLogging\Common\FailOpenReporter;
use Maatify\EventLogging\Common\MetadataEncoder;
use Maatify\EventLogging\Common\MetadataSanitizer;
use Maatify\EventLogging\Common\RequestContext;
use Maatify\EventLogging\Common\TextLimiter;
use Maatify\EventLogging\Common\UrlSanitizer;
use Maatify\SharedCommon\Contracts\ClockInterface;
use Psr\Log\LoggerInterface;
use Ramsey\Uuid\Uuid;
use Throwable;

/**
 * Records audit trail events and fails open.
 *
 * When an event cannot be stored, the call still returns normally. The reason goes only to the fallback logger.
 */
class AuditTrailRecorder
{
    private readonly AuditTrailPolicyInterface $policy;
    private FailOpenReporter $reporter;
    private RequestContext $requestContext;

    /**
     * @param LoggerInterface|null $fallbackLogger Receives failures and dropped data. Its own failures are ignored.
     * @param AuditTrailPolicyInterface|null $policy Null uses the default policy.
     */
    public function __construct(
        private readonly AuditTrailWriterInterface $writer,
        private readonly ClockInterface $clock,
        ?LoggerInterface $fallbackLogger = null,
        ?AuditTrailPolicyInterface $policy = null,
    ) {
        $this->policy = $policy ?? new AuditTrailDefaultPolicy();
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
     * Records one event from separate arguments. {@see RecordAuditTrailCommand} describes them.
     *
     * An invalid value is reported with its reason and the event is not stored. Nothing is thrown, except the
     * `TypeError` of PHP for an argument that does not have the declared type.
     *
     * @param array<string, mixed>|null $metadata
     */
    public function record(
        string $eventKey,
        string|AuditTrailActorTypeEnum $actorType,
        int|string|null $actorId,
        string $entityType,
        int|string|null $entityId,
        ?string $subjectType = null,
        int|string|null $subjectId = null,
        ?array $metadata = null,
        ?string $correlationId = null,
        ?string $requestId = null,
        ?string $routeName = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
        ?string $referrerRouteName = null,
        ?string $referrerPath = null,
        ?string $referrerHost = null,
    ): void {
        try {
            try {
                $command = new RecordAuditTrailCommand(
                    eventKey: $eventKey,
                    actorType: $actorType,
                    actorId: $actorId,
                    entityType: $entityType,
                    entityId: $entityId,
                    subjectType: $subjectType,
                    subjectId: $subjectId,
                    metadata: $metadata,
                    correlationId: $correlationId,
                    requestId: $requestId,
                    routeName: $routeName,
                    ipAddress: $ipAddress,
                    userAgent: $userAgent,
                    referrerRouteName: $referrerRouteName,
                    referrerPath: $referrerPath,
                    referrerHost: $referrerHost,
                );
            } catch (AuditTrailInvalidArgumentException $e) {
                // Only the constructor of the command can throw here, so the message holds no value of the event.
                $this->reporter->forEvent($requestId, $correlationId)->error('AuditTrail logging failed', $e, ['reason' => $e->getMessage()]);

                return;
            }

            $this->recordCommand($command);
        } catch (Throwable $e) {
            $this->reporter->forEvent($requestId, $correlationId)->error('AuditTrail logging failed', $e);
        }
    }

    /**
     * Assigns the event ID and time, applies the policy, and stores the event. Never throws.
     *
     * Long text is cut to its column size and invalid UTF-8 is replaced. Metadata values under sensitive array keys
     * are redacted, but objects are not inspected. Metadata that is too large or cannot be encoded is replaced with
     * an error marker. Only the path of the referrer is kept, without sensitive segments.
     */
    public function recordCommand(RecordAuditTrailCommand $command): void
    {
        $reporter = $this->reporter->forEvent($command->requestId, $command->correlationId);

        try {
            $eventKey = TextLimiter::limit($command->eventKey, 255);
            $referrerPath = $command->referrerPath ?? $this->requestContext->referrerPath;
            $referrerPath = $referrerPath === null ? null : UrlSanitizer::sanitizePath($referrerPath);

            $normalizedActorType = $this->policy->normalizeActorType($command->actorType);
            $metadata = '[]';
            if ($command->metadata !== null && $command->metadata !== []) {
                try {
                    $metadata = MetadataEncoder::encode(MetadataSanitizer::sanitize($command->metadata));
                    if (!$this->policy->validateMetadataSize($metadata)) {
                        $reporter->warning('AuditTrail metadata exceeded limit. Dropping metadata.', [
                            'event_key' => $eventKey,
                            'size' => strlen($metadata),
                        ]);
                        $metadata = '{"error":"Metadata dropped due to size limit"}';
                    }
                } catch (JsonException $e) {
                    $reporter->warning('AuditTrail metadata JSON encoding failed.', ['event_key' => $eventKey], $e);
                    $metadata = '{"error":"Metadata dropped due to encoding error"}';
                }
            }

            $recordDTO = new AuditTrailRecordDTO(
                eventId: Uuid::uuid4()->toString(),
                actorType: TextLimiter::limit($normalizedActorType, 32),
                actorId: $command->actorId,
                eventKey: $eventKey,
                entityType: TextLimiter::limit($command->entityType, 64),
                entityId: $command->entityId,
                subjectType: TextLimiter::limitNullable($command->subjectType, 64),
                subjectId: $command->subjectId,
                referrerRouteName: TextLimiter::limitNullable($command->referrerRouteName ?? $this->requestContext->referrerRouteName, 255),
                referrerPath: TextLimiter::limitNullable($referrerPath, 1024),
                referrerHost: TextLimiter::limitNullable($command->referrerHost ?? $this->requestContext->referrerHost, 255),
                correlationId: TextLimiter::limitNullable($command->correlationId ?? $this->requestContext->correlationId, 36),
                requestId: TextLimiter::limitNullable($command->requestId ?? $this->requestContext->requestId, 64),
                routeName: TextLimiter::limitNullable($command->routeName ?? $this->requestContext->routeName, 255),
                ipAddress: TextLimiter::limitNullable($command->ipAddress ?? $this->requestContext->ipAddress, 45),
                userAgent: TextLimiter::limitNullable($command->userAgent ?? $this->requestContext->userAgent, 512),
                metadata: $metadata,
                occurredAt: $this->clock->now(),
            );

            try {
                $this->writer->write($recordDTO);
            } catch (Throwable $e) {
                $reporter->error('AuditTrail logging failed', $e, ['event_key' => $eventKey]);
            }
        } catch (Throwable $e) {
            $reporter->error('AuditTrail logging failed', $e);
        }
    }
}
