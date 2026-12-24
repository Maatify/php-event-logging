<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DiagnosticsTelemetry\Command;

use Maatify\EventLogging\DiagnosticsTelemetry\Enum\DiagnosticsTelemetryActorTypeInterface;
use Maatify\EventLogging\DiagnosticsTelemetry\Enum\DiagnosticsTelemetrySeverityInterface;
use Maatify\EventLogging\DiagnosticsTelemetry\Exception\DiagnosticsTelemetryInvalidArgumentException;

/**
 * One diagnostics telemetry event to record, as the host supplies it.
 *
 * Diagnostics telemetry events describe technical conditions, such as errors and slow operations. The recorder
 * shortens long text, redacts metadata under sensitive array keys, and adds the event ID and time.
 */
final readonly class RecordDiagnosticsTelemetryCommand
{
    /**
     * @param string $eventKey What happened, such as `query.slow`.
     * @param int|null $durationMs Duration in milliseconds. A value that is negative or above 4,294,967,295 is
     *     recorded as unknown.
     * @param array<mixed>|null $metadata Extra details. Must not contain secrets; redaction finds them only by array
     *     key, not in other values or objects.
     * @throws DiagnosticsTelemetryInvalidArgumentException When the event key is blank, or the actor ID is below 1.
     */
    public function __construct(
        public string $eventKey,
        public DiagnosticsTelemetrySeverityInterface|string $severity,
        public DiagnosticsTelemetryActorTypeInterface|string $actorType,
        public ?int $actorId = null,
        public ?string $correlationId = null,
        public ?string $requestId = null,
        public ?string $routeName = null,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
        public ?int $durationMs = null,
        public ?array $metadata = null,
    ) {
        if (trim($this->eventKey) === '') {
            throw new DiagnosticsTelemetryInvalidArgumentException('Diagnostics telemetry event key must not be empty.');
        }
        if ($this->actorId !== null && $this->actorId < 1) {
            throw new DiagnosticsTelemetryInvalidArgumentException('Diagnostics telemetry actor id must be a positive integer when provided.');
        }
    }
}
