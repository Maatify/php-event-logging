<?php

declare(strict_types=1);

namespace Maatify\EventLogging\SecuritySignals\Service;

use JsonException;
use Maatify\EventLogging\Common\FailOpenReporter;
use Maatify\EventLogging\Common\MetadataEncoder;
use Maatify\EventLogging\Common\MetadataSanitizer;
use Maatify\EventLogging\Common\TextLimiter;
use Maatify\EventLogging\SecuritySignals\Command\RecordSecuritySignalCommand;
use Maatify\EventLogging\SecuritySignals\DTO\SecuritySignalRecordDTO;
use Maatify\EventLogging\SecuritySignals\Enum\SecuritySignalActorTypeEnum;
use Maatify\EventLogging\SecuritySignals\Enum\SecuritySignalSeverityEnum;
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
    private readonly FailOpenReporter $reporter;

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
    }

    /**
     * Records one event from separate arguments. {@see RecordSecuritySignalCommand} describes them.
     *
     * Never throws. An invalid value is reported and the event is not stored.
     *
     * @param array<string, mixed>|null $metadata
     */
    public function record(
        string $signalType,
        string|SecuritySignalSeverityEnum $severity,
        string|SecuritySignalActorTypeEnum $actorType,
        ?int $actorId,
        ?array $metadata = null,
        ?string $correlationId = null,
        ?string $requestId = null,
        ?string $routeName = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): void {
        try {
            $this->recordCommand(new RecordSecuritySignalCommand(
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
            ));
        } catch (Throwable $e) {
            $this->reporter->error('SecuritySignals logging failed', [
                'exception' => $e->getMessage(),
            ]);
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
        try {
            $normalizedActorType = $this->policy->normalizeActorType($command->actorType);
            $normalizedSeverity = $this->policy->normalizeSeverity($command->severity);
            if (is_string($command->severity) && strtoupper($command->severity) !== $normalizedSeverity) {
                $this->reporter->warning('SecuritySignals severity is not supported. Recording the policy fallback.', [
                    'signal_type' => TextLimiter::limit($command->signalType, 100),
                    'severity' => TextLimiter::limit($command->severity, 16),
                    'recorded_severity' => $normalizedSeverity,
                ]);
            }

            $safeSignalType = TextLimiter::limit($command->signalType, 100);
            $safeActorType = TextLimiter::limit($normalizedActorType, 32);
            $safeSeverity = TextLimiter::limit($normalizedSeverity, 16);
            $safeCorrelationId = TextLimiter::limitNullable($command->correlationId, 36);
            $safeRequestId = TextLimiter::limitNullable($command->requestId, 64);
            $safeRouteName = TextLimiter::limitNullable($command->routeName, 255);
            $safeIpAddress = TextLimiter::limitNullable($command->ipAddress, 45);
            $safeUserAgent = TextLimiter::limitNullable($command->userAgent, 512);
            $metadata = $command->metadata === null
                ? null
                : MetadataSanitizer::sanitize($command->metadata);

            if ($metadata !== null) {
                try {
                    $metadata = MetadataEncoder::plain($metadata);
                    $json = MetadataEncoder::encode($metadata);
                    if (!$this->policy->validateMetadataSize($json)) {
                        $this->reporter->warning('SecuritySignals metadata exceeded limit. Dropping metadata.', [
                            'signal_type' => $safeSignalType,
                            'size' => strlen($json),
                        ]);
                        $metadata = ['error' => 'Metadata dropped due to size limit'];
                    }
                } catch (JsonException $e) {
                    $this->reporter->warning('SecuritySignals metadata JSON encoding failed.', [
                        'signal_type' => $safeSignalType,
                        'error' => $e->getMessage(),
                    ]);
                    $metadata = ['error' => 'Metadata dropped due to encoding error'];
                }
            } else {
                $metadata = [];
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
            $this->reporter->error('SecuritySignals logging failed', [
                'signal_type' => TextLimiter::limit($command->signalType, 100),
                'exception' => $e->getMessage(),
            ]);
        }
    }
}
