<?php

declare(strict_types=1);

namespace Maatify\EventLogging\SecuritySignals\Service;

use JsonException;
use Maatify\EventLogging\Common\FailOpenReporter;
use Maatify\EventLogging\Common\MetadataEncoder;
use Maatify\EventLogging\Common\MetadataSanitizer;
use Maatify\EventLogging\Common\RequestContext;
use Maatify\EventLogging\Common\TextLimiter;
use Maatify\EventLogging\SecuritySignals\Command\RecordSecuritySignalCommand;
use Maatify\EventLogging\SecuritySignals\DTO\SecuritySignalRecordDTO;
use Maatify\EventLogging\SecuritySignals\Enum\SecuritySignalActorTypeEnum;
use Maatify\EventLogging\SecuritySignals\Enum\SecuritySignalSeverityEnum;
use Maatify\EventLogging\SecuritySignals\Exception\SecuritySignalsInvalidArgumentException;
use Maatify\EventLogging\SecuritySignals\Repository\SecuritySignalsWriterInterface;
use Maatify\SharedCommon\Contracts\ClockInterface;
use Psr\Log\LoggerInterface;
use Ramsey\Uuid\Uuid;
use Throwable;

/**
 * Records security signals and fails open.
 *
 * When an event cannot be stored, the call still returns normally. The reason goes only to the fallback logger.
 */
class SecuritySignalsRecorder
{
    private readonly SecuritySignalsPolicyInterface $policy;
    private FailOpenReporter $reporter;
    private RequestContext $requestContext;

    /**
     * @param LoggerInterface|null $fallbackLogger Receives failures and dropped data. Its own failures are ignored.
     * @param SecuritySignalsPolicyInterface|null $policy Null uses the default policy.
     */
    public function __construct(
        private readonly SecuritySignalsWriterInterface $writer,
        private readonly ClockInterface $clock,
        ?LoggerInterface $fallbackLogger = null,
        ?SecuritySignalsPolicyInterface $policy = null,
    ) {
        $this->policy = $policy ?? new SecuritySignalsDefaultPolicy();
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
     * Records one event from separate arguments. {@see RecordSecuritySignalCommand} describes them.
     *
     * An invalid value is reported with its reason and the event is not stored. Nothing is thrown, except the
     * `TypeError` of PHP for an argument that does not have the declared type.
     *
     * @param array<string, mixed>|null $metadata
     */
    public function record(
        string $signalType,
        string|SecuritySignalSeverityEnum $severity,
        string|SecuritySignalActorTypeEnum $actorType,
        int|string|null $actorId = null,
        ?array $metadata = null,
        ?string $correlationId = null,
        ?string $requestId = null,
        ?string $routeName = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): void {
        try {
            try {
                $command = new RecordSecuritySignalCommand(
                    signalType: $signalType,
                    severity: $severity,
                    actorType: $actorType,
                    actorId: $actorId,
                    metadata: $metadata,
                    correlationId: $correlationId,
                    requestId: $requestId,
                    routeName: $routeName,
                    ipAddress: $ipAddress,
                    userAgent: $userAgent,
                );
            } catch (SecuritySignalsInvalidArgumentException $e) {
                // Only the constructor of the command can throw here, so the message holds no value of the event.
                $this->reporter->forEvent($requestId, $correlationId)->error('SecuritySignals logging failed', $e, ['reason' => $e->getMessage()]);

                return;
            }

            $this->recordCommand($command);
        } catch (Throwable $e) {
            $this->reporter->forEvent($requestId, $correlationId)->error('SecuritySignals logging failed', $e);
        }
    }

    /**
     * Assigns the event ID and time, applies the policy, and stores the event. Never throws.
     *
     * Long text is cut to its column size and invalid UTF-8 is replaced. Metadata values under sensitive array keys
     * are redacted, but objects are not inspected. Metadata that is too large or cannot be encoded is replaced with
     * an error marker. A text severity that the policy replaces is reported.
     */
    public function recordCommand(RecordSecuritySignalCommand $command): void
    {
        $reporter = $this->reporter->forEvent($command->requestId, $command->correlationId);

        try {
            $normalizedActorType = $this->policy->normalizeActorType($command->actorType);
            $normalizedSeverity = $this->policy->normalizeSeverity($command->severity);
            $safeSeverity = TextLimiter::limit($normalizedSeverity, 16);
            if (is_string($command->severity) && strtoupper($command->severity) !== $normalizedSeverity) {
                $reporter->warning('SecuritySignals severity is not supported. Recording the policy fallback.', [
                    'signal_type' => TextLimiter::limit($command->signalType, 100),
                    'severity' => TextLimiter::limit($command->severity, 16),
                    'recorded_severity' => $safeSeverity,
                ]);
            }

            $safeSignalType = TextLimiter::limit($command->signalType, 100);
            $safeActorType = TextLimiter::limit($normalizedActorType, 32);
            $safeCorrelationId = TextLimiter::limitNullable($command->correlationId ?? $this->requestContext->correlationId, 36);
            $safeRequestId = TextLimiter::limitNullable($command->requestId ?? $this->requestContext->requestId, 64);
            $safeRouteName = TextLimiter::limitNullable($command->routeName ?? $this->requestContext->routeName, 255);
            $safeIpAddress = TextLimiter::limitNullable($command->ipAddress ?? $this->requestContext->ipAddress, 45);
            $safeUserAgent = TextLimiter::limitNullable($command->userAgent ?? $this->requestContext->userAgent, 512);
            $metadata = '[]';
            if ($command->metadata !== null && $command->metadata !== []) {
                try {
                    $metadata = MetadataEncoder::encode(MetadataSanitizer::sanitize($command->metadata));
                    if (!$this->policy->validateMetadataSize($metadata)) {
                        $reporter->warning('SecuritySignals metadata exceeded limit. Dropping metadata.', [
                            'signal_type' => $safeSignalType,
                            'size' => strlen($metadata),
                        ]);
                        $metadata = '{"error":"Metadata dropped due to size limit"}';
                    }
                } catch (JsonException $e) {
                    $reporter->warning('SecuritySignals metadata JSON encoding failed.', ['signal_type' => $safeSignalType], $e);
                    $metadata = '{"error":"Metadata dropped due to encoding error"}';
                }
            }

            $recordDTO = new SecuritySignalRecordDTO(
                eventId: Uuid::uuid4()->toString(),
                actorType: $safeActorType,
                actorId: $command->actorId,
                signalType: $safeSignalType,
                severity: $safeSeverity,
                correlationId: $safeCorrelationId,
                requestId: $safeRequestId,
                routeName: $safeRouteName,
                ipAddress: $safeIpAddress,
                userAgent: $safeUserAgent,
                metadata: $metadata,
                occurredAt: $this->clock->now(),
            );

            $this->writer->write($recordDTO);
        } catch (Throwable $e) {
            $reporter->error('SecuritySignals logging failed', $e, ['signal_type' => TextLimiter::limit($command->signalType, 100)]);
        }
    }
}
