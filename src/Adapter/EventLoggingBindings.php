<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Adapter;

use Maatify\EventLogging\AuditTrail\Repository\AuditTrailAdminQueryInterface;
use Maatify\EventLogging\AuditTrail\Repository\AuditTrailQueryInterface;
use Maatify\EventLogging\AuditTrail\Repository\Mysql\AuditTrailAdminQueryMysqlRepository;
use Maatify\EventLogging\AuditTrail\Repository\Mysql\AuditTrailQueryMysqlRepository;
use Maatify\EventLogging\AuditTrail\Service\AuditTrailReader;
use Maatify\EventLogging\AuditTrail\Service\AuditTrailRecorder;
use Maatify\EventLogging\AuthoritativeAudit\Repository\AuthoritativeAuditAdminQueryInterface;
use Maatify\EventLogging\AuthoritativeAudit\Repository\AuthoritativeAuditQueryInterface;
use Maatify\EventLogging\AuthoritativeAudit\Repository\Mysql\AuthoritativeAuditAdminQueryMysqlRepository;
use Maatify\EventLogging\AuthoritativeAudit\Repository\Mysql\AuthoritativeAuditQueryMysqlRepository;
use Maatify\EventLogging\AuthoritativeAudit\Service\AuthoritativeAuditReader;
use Maatify\EventLogging\AuthoritativeAudit\Service\AuthoritativeAuditRecorder;
use Maatify\EventLogging\BehaviorTrace\Repository\BehaviorTraceAdminQueryInterface;
use Maatify\EventLogging\BehaviorTrace\Repository\BehaviorTraceQueryInterface;
use Maatify\EventLogging\BehaviorTrace\Repository\Mysql\BehaviorTraceAdminQueryMysqlRepository;
use Maatify\EventLogging\BehaviorTrace\Repository\Mysql\BehaviorTraceQueryMysqlRepository;
use Maatify\EventLogging\BehaviorTrace\Service\BehaviorTraceReader;
use Maatify\EventLogging\BehaviorTrace\Service\BehaviorTraceRecorder;
use Maatify\EventLogging\DeliveryOperations\Repository\DeliveryOperationsAdminQueryInterface;
use Maatify\EventLogging\DeliveryOperations\Repository\DeliveryOperationsQueryInterface;
use Maatify\EventLogging\DeliveryOperations\Repository\Mysql\DeliveryOperationsAdminQueryMysqlRepository;
use Maatify\EventLogging\DeliveryOperations\Repository\Mysql\DeliveryOperationsQueryMysqlRepository;
use Maatify\EventLogging\DeliveryOperations\Service\DeliveryOperationsReader;
use Maatify\EventLogging\DeliveryOperations\Service\DeliveryOperationsRecorder;
use Maatify\EventLogging\DiagnosticsTelemetry\Repository\DiagnosticsTelemetryAdminQueryInterface;
use Maatify\EventLogging\DiagnosticsTelemetry\Repository\DiagnosticsTelemetryQueryInterface;
use Maatify\EventLogging\DiagnosticsTelemetry\Repository\Mysql\DiagnosticsTelemetryAdminQueryMysqlRepository;
use Maatify\EventLogging\DiagnosticsTelemetry\Repository\Mysql\DiagnosticsTelemetryQueryMysqlRepository;
use Maatify\EventLogging\DiagnosticsTelemetry\Service\DiagnosticsTelemetryReader;
use Maatify\EventLogging\DiagnosticsTelemetry\Service\DiagnosticsTelemetryRecorder;
use Maatify\EventLogging\Facade\EventLoggingProvider;
use Maatify\EventLogging\Facade\EventReadingProvider;
use Maatify\EventLogging\Factory\EventLoggingProviderFactory;
use Maatify\EventLogging\SecuritySignals\Repository\SecuritySignalsAdminQueryInterface;
use Maatify\EventLogging\SecuritySignals\Repository\SecuritySignalsQueryInterface;
use Maatify\EventLogging\SecuritySignals\Repository\Mysql\SecuritySignalsAdminQueryMysqlRepository;
use Maatify\EventLogging\SecuritySignals\Repository\Mysql\SecuritySignalsQueryMysqlRepository;
use Maatify\EventLogging\SecuritySignals\Service\SecuritySignalsReader;
use Maatify\EventLogging\SecuritySignals\Service\SecuritySignalsRecorder;
use Maatify\SharedCommon\Contracts\ClockInterface;
use PDO;
use Psr\Log\LoggerInterface;

/** Optional container definitions, for a host that wires the package through dependency injection. */
final class EventLoggingBindings
{
    /**
     * Returns one plain closure per service: the two providers, the six recorders, the six readers, and the cursor
     * query and Admin Query interfaces of the six domains.
     *
     * The container must provide `PDO` and `ClockInterface`. Recording and reading use the same connection.
     *
     * Only the fail-open domains use `LoggerInterface`. It may be missing when the container has a `has()` method
     * that reports this. A container without `has()` is always asked for it. An entry that is not a logger is
     * ignored, as if it were missing. An exception that the container throws for any entry reaches the host unchanged.
     *
     * A closure throws `LogicException` when it receives anything without a `get()` method.
     *
     * @return array<class-string, callable(mixed): object>
     */
    public static function definitions(): array
    {
        return [
            EventLoggingProvider::class => static fn($container): EventLoggingProvider => EventLoggingProviderFactory::createDefault(
                self::pdo($container),
                self::clock($container),
                self::optionalLogger($container),
            ),
            AuthoritativeAuditRecorder::class => static fn($container): AuthoritativeAuditRecorder => self::provider($container)->authoritativeAudit(),
            AuditTrailRecorder::class => static fn($container): AuditTrailRecorder => self::provider($container)->auditTrail(),
            SecuritySignalsRecorder::class => static fn($container): SecuritySignalsRecorder => self::provider($container)->securitySignals(),
            BehaviorTraceRecorder::class => static fn($container): BehaviorTraceRecorder => self::provider($container)->behaviorTrace(),
            DiagnosticsTelemetryRecorder::class => static fn($container): DiagnosticsTelemetryRecorder => self::provider($container)->diagnosticsTelemetry(),
            DeliveryOperationsRecorder::class => static fn($container): DeliveryOperationsRecorder => self::provider($container)->deliveryOperations(),
            AuthoritativeAuditQueryInterface::class => static fn($container): AuthoritativeAuditQueryInterface => new AuthoritativeAuditQueryMysqlRepository(self::pdo($container)),
            AuditTrailQueryInterface::class => static fn($container): AuditTrailQueryInterface => new AuditTrailQueryMysqlRepository(self::pdo($container)),
            SecuritySignalsQueryInterface::class => static fn($container): SecuritySignalsQueryInterface => new SecuritySignalsQueryMysqlRepository(self::pdo($container)),
            BehaviorTraceQueryInterface::class => static fn($container): BehaviorTraceQueryInterface => new BehaviorTraceQueryMysqlRepository(self::pdo($container)),
            DiagnosticsTelemetryQueryInterface::class => static fn($container): DiagnosticsTelemetryQueryInterface => new DiagnosticsTelemetryQueryMysqlRepository(self::pdo($container)),
            DeliveryOperationsQueryInterface::class => static fn($container): DeliveryOperationsQueryInterface => new DeliveryOperationsQueryMysqlRepository(self::pdo($container)),
            EventReadingProvider::class => static fn($container): EventReadingProvider => EventLoggingProviderFactory::createReader(self::pdo($container)),
            AuthoritativeAuditReader::class => static fn($container): AuthoritativeAuditReader => self::reader($container)->authoritativeAudit(),
            AuditTrailReader::class => static fn($container): AuditTrailReader => self::reader($container)->auditTrail(),
            SecuritySignalsReader::class => static fn($container): SecuritySignalsReader => self::reader($container)->securitySignals(),
            BehaviorTraceReader::class => static fn($container): BehaviorTraceReader => self::reader($container)->behaviorTrace(),
            DiagnosticsTelemetryReader::class => static fn($container): DiagnosticsTelemetryReader => self::reader($container)->diagnosticsTelemetry(),
            DeliveryOperationsReader::class => static fn($container): DeliveryOperationsReader => self::reader($container)->deliveryOperations(),
            AuthoritativeAuditAdminQueryInterface::class => static fn($container): AuthoritativeAuditAdminQueryInterface => new AuthoritativeAuditAdminQueryMysqlRepository(self::pdo($container)),
            AuditTrailAdminQueryInterface::class => static fn($container): AuditTrailAdminQueryInterface => new AuditTrailAdminQueryMysqlRepository(self::pdo($container)),
            SecuritySignalsAdminQueryInterface::class => static fn($container): SecuritySignalsAdminQueryInterface => new SecuritySignalsAdminQueryMysqlRepository(self::pdo($container)),
            BehaviorTraceAdminQueryInterface::class => static fn($container): BehaviorTraceAdminQueryInterface => new BehaviorTraceAdminQueryMysqlRepository(self::pdo($container)),
            DiagnosticsTelemetryAdminQueryInterface::class => static fn($container): DiagnosticsTelemetryAdminQueryInterface => new DiagnosticsTelemetryAdminQueryMysqlRepository(self::pdo($container)),
            DeliveryOperationsAdminQueryInterface::class => static fn($container): DeliveryOperationsAdminQueryInterface => new DeliveryOperationsAdminQueryMysqlRepository(self::pdo($container)),
        ];
    }

    private static function provider(mixed $container): EventLoggingProvider
    {
        $provider = self::get($container, EventLoggingProvider::class);
        assert($provider instanceof EventLoggingProvider);

        return $provider;
    }

    private static function reader(mixed $container): EventReadingProvider
    {
        $provider = self::get($container, EventReadingProvider::class);
        assert($provider instanceof EventReadingProvider);

        return $provider;
    }

    private static function pdo(mixed $container): PDO
    {
        $pdo = self::get($container, PDO::class);
        assert($pdo instanceof PDO);

        return $pdo;
    }

    private static function clock(mixed $container): ClockInterface
    {
        $clock = self::get($container, ClockInterface::class);
        assert($clock instanceof ClockInterface);

        return $clock;
    }

    /**
     * Returns null when the container reports that it has no logger, or returns something else for it.
     *
     * A container without `has()` is asked directly, so its own error for a missing entry reaches the caller.
     */
    private static function optionalLogger(mixed $container): ?LoggerInterface
    {
        if (is_object($container) && is_callable([$container, 'has']) && ! call_user_func([$container, 'has'], LoggerInterface::class)) {
            return null;
        }

        $logger = self::get($container, LoggerInterface::class);

        return $logger instanceof LoggerInterface ? $logger : null;
    }

    /** @throws \LogicException When the container has no `get()` method. */
    private static function get(mixed $container, string $id): mixed
    {
        if (! is_object($container) || ! is_callable([$container, 'get'])) {
            throw new \LogicException('Event logging DI bindings require a container object with a get(string $id) method.');
        }

        return call_user_func([$container, 'get'], $id);
    }
}
