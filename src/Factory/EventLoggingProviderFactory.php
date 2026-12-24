<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Factory;

use Maatify\EventLogging\AuditTrail\Factory\AuditTrailFactory;
use Maatify\EventLogging\AuthoritativeAudit\Factory\AuthoritativeAuditFactory;
use Maatify\EventLogging\BehaviorTrace\Factory\BehaviorTraceFactory;
use Maatify\EventLogging\DeliveryOperations\Factory\DeliveryOperationsFactory;
use Maatify\EventLogging\DiagnosticsTelemetry\Factory\DiagnosticsTelemetryFactory;
use Maatify\EventLogging\Facade\EventLoggingProvider;
use Maatify\EventLogging\SecuritySignals\Factory\SecuritySignalsFactory;
use Maatify\SharedCommon\Contracts\ClockInterface;
use PDO;
use Psr\Log\LoggerInterface;

/** Builds the provider with MySQL storage and the default policies. */
final class EventLoggingProviderFactory
{
    /**
     * Shares one connection and one clock between all domains. Use a domain factory to set a custom policy.
     *
     * @param PDO $pdo Authoritative audit events join the transaction that is open on this connection.
     * @param LoggerInterface|null $psrLogger Receives the problems of the five fail-open domains. Without it they are
     *     not reported.
     */
    public static function createDefault(
        PDO $pdo,
        ClockInterface $clock,
        ?LoggerInterface $psrLogger = null,
    ): EventLoggingProvider {
        return new EventLoggingProvider(
            AuthoritativeAuditFactory::create($pdo, $clock),
            AuditTrailFactory::create($pdo, $clock, $psrLogger),
            SecuritySignalsFactory::create($pdo, $clock, $psrLogger),
            BehaviorTraceFactory::create($pdo, $clock, $psrLogger),
            DiagnosticsTelemetryFactory::create($pdo, $clock, $psrLogger),
            DeliveryOperationsFactory::create($pdo, $clock, $psrLogger),
        );
    }
}
