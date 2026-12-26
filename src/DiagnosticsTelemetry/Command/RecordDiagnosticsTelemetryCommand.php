<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DiagnosticsTelemetry\Command;

use Maatify\EventLogging\Common\HostId;
use Maatify\EventLogging\DiagnosticsTelemetry\Enum\DiagnosticsTelemetryActorTypeInterface;
use Maatify\EventLogging\DiagnosticsTelemetry\Enum\DiagnosticsTelemetrySeverityInterface;
use Maatify\EventLogging\DiagnosticsTelemetry\Exception\DiagnosticsTelemetryInvalidArgumentException;

/**
 * One diagnostics telemetry event to record, as the host supplies it.
 *
 * Diagnostics telemetry events describe technical conditions, such as errors and slow operations. The recorder
 * shortens long text, redacts metadata under sensitive array keys, and adds the event ID and time.
 *
 * An ID of the host is an integer from 1, or text of 1 to 64 visible ASCII characters. It is held as text.
 */
final readonly class RecordDiagnosticsTelemetryCommand
{
    public ?string $actorId;

    /**
     * @param string $eventKey What happened, such as `query.slow`.
     * @param array<mixed>|null $metadata Extra details. Must not contain secrets; redaction finds them only by array
     *     key, not in other values or objects.
     * @param int|null $durationMs Duration in milliseconds. A value that is negative or above 4,294,967,295 is
     *     recorded as unknown.
     * @throws DiagnosticsTelemetryInvalidArgumentException When the event key is blank, or the actor ID is not valid.
     */
    public function __construct(
        public string $eventKey,
        public DiagnosticsTelemetrySeverityInterface|string $severity,
        public DiagnosticsTelemetryActorTypeInterface|string $actorType,
        int|string|null $actorId = null,
        public ?array $metadata = null,
        public ?string $correlationId = null,
        public ?string $requestId = null,
        public ?string $routeName = null,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
        public ?int $durationMs = null,
    ) {
        if (trim($this->eventKey) === '') {
            throw new DiagnosticsTelemetryInvalidArgumentException('Diagnostics telemetry event key must not be empty.');
        }
        if ($actorId !== null && ! HostId::isValid($actorId)) {
            throw new DiagnosticsTelemetryInvalidArgumentException('Diagnostics telemetry actor id ' . HostId::RULE);
        }
        $this->actorId = HostId::toText($actorId);
    }
}
