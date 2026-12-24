<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Facade;

use Maatify\EventLogging\AuditTrail\Service\AuditTrailRecorder;
use Maatify\EventLogging\AuthoritativeAudit\Service\AuthoritativeAuditRecorder;
use Maatify\EventLogging\BehaviorTrace\Service\BehaviorTraceRecorder;
use Maatify\EventLogging\DeliveryOperations\Service\DeliveryOperationsRecorder;
use Maatify\EventLogging\DiagnosticsTelemetry\Service\DiagnosticsTelemetryRecorder;
use Maatify\EventLogging\SecuritySignals\Service\SecuritySignalsRecorder;

/**
 * Gives access to the recorders of the six domains.
 *
 * It does not choose a domain. The host records each event in the one domain that matches its purpose.
 */
final class EventLoggingProvider
{
    public function __construct(
        private readonly AuthoritativeAuditRecorder $authoritativeAudit,
        private readonly AuditTrailRecorder $auditTrail,
        private readonly SecuritySignalsRecorder $securitySignals,
        private readonly BehaviorTraceRecorder $behaviorTrace,
        private readonly DiagnosticsTelemetryRecorder $diagnosticsTelemetry,
        private readonly DeliveryOperationsRecorder $deliveryOperations,
    ) {}

    /** Security and governance changes. This recorder fails closed. */
    public function authoritativeAudit(): AuthoritativeAuditRecorder
    {
        return $this->authoritativeAudit;
    }

    /** Who viewed, searched or exported which data. */
    public function auditTrail(): AuditTrailRecorder
    {
        return $this->auditTrail;
    }

    /** Suspicious or denied activity. */
    public function securitySignals(): SecuritySignalsRecorder
    {
        return $this->securitySignals;
    }

    /** Operational changes, not reads. */
    public function behaviorTrace(): BehaviorTraceRecorder
    {
        return $this->behaviorTrace;
    }

    /** Technical conditions. */
    public function diagnosticsTelemetry(): DiagnosticsTelemetryRecorder
    {
        return $this->diagnosticsTelemetry;
    }

    /** States of asynchronous work. */
    public function deliveryOperations(): DeliveryOperationsRecorder
    {
        return $this->deliveryOperations;
    }
}
