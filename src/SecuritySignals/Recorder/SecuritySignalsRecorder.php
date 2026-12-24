<?php

declare(strict_types=1);

namespace Maatify\EventLogging\SecuritySignals\Recorder;

use Maatify\EventLogging\Common\FailOpenReporter;
use Maatify\EventLogging\Common\TextLimiter;
use Maatify\EventLogging\SecuritySignals\Command\RecordSecuritySignalCommand;
use Maatify\EventLogging\SecuritySignals\Contract\SecuritySignalsLoggerInterface;
use Maatify\EventLogging\SecuritySignals\Contract\SecuritySignalsPolicyInterface;
use Maatify\EventLogging\SecuritySignals\DTO\SecuritySignalRecordDTO;
use Maatify\EventLogging\SecuritySignals\Enum\SecuritySignalActorTypeEnum;
use Maatify\EventLogging\SecuritySignals\Enum\SecuritySignalSeverityEnum;
use Maatify\EventLogging\Common\MetadataSanitizer;
use Maatify\SharedCommon\Contracts\ClockInterface;
use Psr\Log\LoggerInterface;
use Ramsey\Uuid\Uuid;
use JsonException;
use Throwable;

class SecuritySignalsRecorder
{
    private readonly SecuritySignalsPolicyInterface $policy;
    private readonly FailOpenReporter $reporter;

    public function __construct(
        private readonly SecuritySignalsLoggerInterface $logger,
        private readonly ClockInterface $clock,
        ?LoggerInterface $fallbackLogger = null,
        ?SecuritySignalsPolicyInterface $policy = null
    ) {
        $this->policy = $policy ?? new SecuritySignalsDefaultPolicy();
        $this->reporter = new FailOpenReporter($fallbackLogger);
    }

    /**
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
        ?string $userAgent = null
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
                    userAgent: $userAgent
                ));
            } catch (Throwable $e) {
            $this->reporter->error('SecuritySignals logging failed', [
                'exception' => $e->getMessage(),
            ]);
        }
    }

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
                    $json = json_encode($metadata, JSON_THROW_ON_ERROR);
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
                occurredAt: $this->clock->now()
            );

            $this->logger->write($recordDTO);
        } catch (Throwable $e) {
            $this->reporter->error('SecuritySignals logging failed', [
                'signal_type' => TextLimiter::limit($command->signalType, 100),
                'exception' => $e->getMessage(),
            ]);
        }
    }
}
