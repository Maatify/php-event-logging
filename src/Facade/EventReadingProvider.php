<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Facade;

use Maatify\EventLogging\AuditTrail\Service\AuditTrailReader;
use Maatify\EventLogging\AuthoritativeAudit\Service\AuthoritativeAuditReader;
use Maatify\EventLogging\BehaviorTrace\Service\BehaviorTraceReader;
use Maatify\EventLogging\DeliveryOperations\Service\DeliveryOperationsReader;
use Maatify\EventLogging\DiagnosticsTelemetry\Service\DiagnosticsTelemetryReader;
use Maatify\EventLogging\SecuritySignals\Service\SecuritySignalsReader;

/**
 * Gives access to the readers of the six domains. {@see EventLoggingProvider} gives access to the recorders.
 *
 * Reads never fail open: a failure reaches the caller. The host checks who may see the events.
 */
final readonly class EventReadingProvider
{
    public function __construct(
        private AuthoritativeAuditReader $authoritativeAudit,
        private AuditTrailReader $auditTrail,
        private SecuritySignalsReader $securitySignals,
        private BehaviorTraceReader $behaviorTrace,
        private DiagnosticsTelemetryReader $diagnosticsTelemetry,
        private DeliveryOperationsReader $deliveryOperations,
    ) {}

    /** Security and governance changes. It reads the log table, which this package does not fill. */
    public function authoritativeAudit(): AuthoritativeAuditReader
    {
        return $this->authoritativeAudit;
    }

    /** Who viewed, searched or exported which data. */
    public function auditTrail(): AuditTrailReader
    {
        return $this->auditTrail;
    }

    /** Suspicious or denied activity. */
    public function securitySignals(): SecuritySignalsReader
    {
        return $this->securitySignals;
    }

    /** Operational changes, not reads. */
    public function behaviorTrace(): BehaviorTraceReader
    {
        return $this->behaviorTrace;
    }

    /** Technical conditions. */
    public function diagnosticsTelemetry(): DiagnosticsTelemetryReader
    {
        return $this->diagnosticsTelemetry;
    }

    /** States of asynchronous work. */
    public function deliveryOperations(): DeliveryOperationsReader
    {
        return $this->deliveryOperations;
    }
}
