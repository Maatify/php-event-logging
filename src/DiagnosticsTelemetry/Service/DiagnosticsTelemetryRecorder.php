<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DiagnosticsTelemetry\Service;

use JsonException;
use Maatify\EventLogging\Common\FailOpenReporter;
use Maatify\EventLogging\Common\MetadataEncoder;
use Maatify\EventLogging\Common\MetadataSanitizer;
use Maatify\EventLogging\Common\RequestContext;
use Maatify\EventLogging\Common\TextLimiter;
use Maatify\EventLogging\DiagnosticsTelemetry\Command\RecordDiagnosticsTelemetryCommand;
use Maatify\EventLogging\DiagnosticsTelemetry\DTO\DiagnosticsTelemetryRecordDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\Enum\DiagnosticsTelemetryActorTypeInterface;
use Maatify\EventLogging\DiagnosticsTelemetry\Enum\DiagnosticsTelemetrySeverityInterface;
use Maatify\EventLogging\DiagnosticsTelemetry\Exception\DiagnosticsTelemetryInvalidArgumentException;
use Maatify\EventLogging\DiagnosticsTelemetry\Repository\DiagnosticsTelemetryWriterInterface;
use Maatify\SharedCommon\Contracts\ClockInterface;
use Psr\Log\LoggerInterface;
use Ramsey\Uuid\Uuid;
use Throwable;

/**
 * Records diagnostics telemetry events and fails open.
 *
 * When an event cannot be stored, the call still returns normally. The reason goes only to the fallback logger.
 */
class DiagnosticsTelemetryRecorder
{
    /** Largest value of the `duration_ms` column. */
    private const int MAX_DURATION_MS = 4_294_967_295;

    private readonly DiagnosticsTelemetryPolicyInterface $policy;
    private FailOpenReporter $reporter;
    private RequestContext $requestContext;

    /**
     * @param LoggerInterface|null $fallbackLogger Receives failures and dropped data. Its own failures are ignored.
     * @param DiagnosticsTelemetryPolicyInterface|null $policy Null uses the default policy.
     */
    public function __construct(
        private readonly DiagnosticsTelemetryWriterInterface $writer,
        private readonly ClockInterface $clock,
        ?LoggerInterface $fallbackLogger = null,
        ?DiagnosticsTelemetryPolicyInterface $policy = null,
    ) {
        $this->policy = $policy ?? new DiagnosticsTelemetryDefaultPolicy();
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
     * Records one event from separate arguments. {@see RecordDiagnosticsTelemetryCommand} describes them.
     *
     * An invalid value is reported with its reason and the event is not stored. Nothing is thrown, except the
     * `TypeError` of PHP for an argument that does not have the declared type.
     *
     * @param array<mixed>|null $metadata
     */
    public function record(
        string $eventKey,
        DiagnosticsTelemetrySeverityInterface|string $severity,
        DiagnosticsTelemetryActorTypeInterface|string $actorType,
        int|string|null $actorId = null,
        ?array $metadata = null,
        ?string $correlationId = null,
        ?string $requestId = null,
        ?string $routeName = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
        ?int $durationMs = null,
    ): void {
        try {
            try {
                $command = new RecordDiagnosticsTelemetryCommand(
                    eventKey: $eventKey,
                    severity: $severity,
                    actorType: $actorType,
                    actorId: $actorId,
                    metadata: $metadata,
                    correlationId: $correlationId,
                    requestId: $requestId,
                    routeName: $routeName,
                    ipAddress: $ipAddress,
                    userAgent: $userAgent,
                    durationMs: $durationMs,
                );
            } catch (DiagnosticsTelemetryInvalidArgumentException $e) {
                // Only the constructor of the command can throw here, so the message holds no value of the event.
                $this->reporter->forEvent($requestId, $correlationId)->error('Telemetry logging failed', $e, ['reason' => $e->getMessage()]);

                return;
            }

            $this->recordCommand($command);
        } catch (Throwable $e) {
            $this->reporter->forEvent($requestId, $correlationId)->error('Telemetry logging failed', $e);
        }
    }

    /**
     * Assigns the event ID and time, applies the policy, and stores the event. Never throws.
     *
     * Long text is cut to its column size and invalid UTF-8 is replaced; the actor type and severity from the policy
     * are stored as given. Metadata values under sensitive array keys are redacted, but objects are not inspected.
     * Metadata that is too large or cannot be encoded is replaced with an error marker. A duration that is
     * negative or does not fit its column is reported and recorded as unknown.
     */
    public function recordCommand(RecordDiagnosticsTelemetryCommand $command): void
    {
        $reporter = $this->reporter->forEvent($command->requestId, $command->correlationId);

        try {
            $eventKey = TextLimiter::limit($command->eventKey, 255);
            $correlationId = TextLimiter::limitNullable($command->correlationId ?? $this->requestContext->correlationId, 36);
            $requestId = TextLimiter::limitNullable($command->requestId ?? $this->requestContext->requestId, 64);
            $routeName = TextLimiter::limitNullable($command->routeName ?? $this->requestContext->routeName, 255);
            $ipAddress = TextLimiter::limitNullable($command->ipAddress ?? $this->requestContext->ipAddress, 45);
            $userAgent = TextLimiter::limitNullable($command->userAgent ?? $this->requestContext->userAgent, 512);
            $durationMs = $command->durationMs;

            if ($durationMs !== null && ($durationMs < 0 || $durationMs > self::MAX_DURATION_MS)) {
                $reporter->warning('Telemetry duration is out of range. Recording it as unknown.', [
                    'event_key' => $eventKey,
                    'duration_ms' => $durationMs,
                ]);
                $durationMs = null;
            }

            $normalizedSeverity = $this->policy->normalizeSeverity($command->severity);
            $normalizedActorType = $this->policy->normalizeActorType($command->actorType);
            $metadata = '{}';
            if ($command->metadata !== null && $command->metadata !== []) {
                try {
                    $metadata = MetadataEncoder::encode(MetadataSanitizer::sanitize($command->metadata));
                    if (!$this->policy->validateMetadataSize($metadata)) {
                        $reporter->warning('Telemetry metadata exceeded limit. Dropping metadata.', [
                            'event_key' => $eventKey,
                            'size' => strlen($metadata),
                        ]);
                        $metadata = '{"error":"Metadata dropped due to size limit"}';
                    }
                } catch (JsonException $e) {
                    $reporter->warning('Telemetry metadata JSON encoding failed.', ['event_key' => $eventKey], $e);
                    $metadata = '{"error":"Metadata dropped due to encoding error"}';
                }
            }

            $occurredAt = $this->clock->now();
            $eventId = Uuid::uuid4()->toString();

            try {
                $this->writer->write(new DiagnosticsTelemetryRecordDTO(
                    eventId: $eventId,
                    eventKey: $eventKey,
                    severity: $normalizedSeverity->value(),
                    actorType: $normalizedActorType->value(),
                    actorId: $command->actorId,
                    correlationId: $correlationId,
                    requestId: $requestId,
                    routeName: $routeName,
                    ipAddress: $ipAddress,
                    userAgent: $userAgent,
                    durationMs: $durationMs,
                    metadata: $metadata,
                    occurredAt: $occurredAt,
                ));
            } catch (Throwable $e) {
                $reporter->error('Telemetry logging failed', $e, ['event_key' => $eventKey]);
            }
        } catch (Throwable $e) {
            $reporter->error('Telemetry logging failed', $e);
        }
    }
}
