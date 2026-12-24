<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DiagnosticsTelemetry\Service;

use Maatify\EventLogging\DiagnosticsTelemetry\Enum\DiagnosticsTelemetryActorTypeInterface;
use Maatify\EventLogging\DiagnosticsTelemetry\Enum\DiagnosticsTelemetrySeverityInterface;

/**
 * Rules that the recorder applies before it stores a diagnostics telemetry event. Implement it to replace the
 * defaults.
 */
interface DiagnosticsTelemetryPolicyInterface
{
    /**
     * Returns the actor type to record. It must fit 32 characters, because the recorder does not shorten it and the
     * database can reject a longer one. The method also converts stored values, so it must accept its own results.
     */
    public function normalizeActorType(string|DiagnosticsTelemetryActorTypeInterface $actorType): DiagnosticsTelemetryActorTypeInterface;

    /**
     * Returns the severity to record. It must fit 16 characters, because the recorder does not shorten it and the
     * database can reject a longer one. The method also converts stored values, so it must accept its own results.
     */
    public function normalizeSeverity(string|DiagnosticsTelemetrySeverityInterface $severity): DiagnosticsTelemetrySeverityInterface;

    /**
     * Tells whether the encoded metadata may be stored.
     *
     * The recorder replaces rejected metadata with an error marker and still records the event.
     *
     * @param string $json Sanitized metadata as JSON.
     */
    public function validateMetadataSize(string $json): bool;
}
