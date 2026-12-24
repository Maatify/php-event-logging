<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Facade;

use Maatify\EventLogging\AuditTrail\Service\AuditTrailRecorder;
use Maatify\EventLogging\AuthoritativeAudit\Service\AuthoritativeAuditRecorder;
use Maatify\EventLogging\BehaviorTrace\Service\BehaviorTraceRecorder;
use Maatify\EventLogging\DeliveryOperations\Service\DeliveryOperationsRecorder;
use Maatify\EventLogging\DiagnosticsTelemetry\Service\DiagnosticsTelemetryRecorder;
use Maatify\EventLogging\SecuritySignals\Service\SecuritySignalsRecorder;

final class EventLoggingProvider
{
    public function __construct(
        private readonly AuthoritativeAuditRecorder $authoritativeAudit,
        private readonly AuditTrailRecorder $auditTrail,
        private readonly SecuritySignalsRecorder $securitySignals,
        private readonly BehaviorTraceRecorder $behaviorTrace,
        private readonly DiagnosticsTelemetryRecorder $diagnosticsTelemetry,
        private readonly DeliveryOperationsRecorder $deliveryOperations
    ) {
    }

    public function authoritativeAudit(): AuthoritativeAuditRecorder
    {
        return $this->authoritativeAudit;
    }

    public function auditTrail(): AuditTrailRecorder
    {
        return $this->auditTrail;
    }

    public function securitySignals(): SecuritySignalsRecorder
    {
        return $this->securitySignals;
    }

    public function behaviorTrace(): BehaviorTraceRecorder
    {
        return $this->behaviorTrace;
    }

    public function diagnosticsTelemetry(): DiagnosticsTelemetryRecorder
    {
        return $this->diagnosticsTelemetry;
    }

    public function deliveryOperations(): DeliveryOperationsRecorder
    {
        return $this->deliveryOperations;
    }
}
