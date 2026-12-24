<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\Adapter;

use Maatify\EventLogging\Adapter\EventLoggingBindings;
use Maatify\EventLogging\AuditTrail\Repository\AuditTrailQueryInterface;
use Maatify\EventLogging\AuditTrail\Service\AuditTrailRecorder;
use Maatify\EventLogging\AuthoritativeAudit\Repository\AuthoritativeAuditQueryInterface;
use Maatify\EventLogging\AuthoritativeAudit\Service\AuthoritativeAuditRecorder;
use Maatify\EventLogging\BehaviorTrace\Repository\BehaviorTraceQueryInterface;
use Maatify\EventLogging\BehaviorTrace\Service\BehaviorTraceRecorder;
use Maatify\EventLogging\DeliveryOperations\Repository\DeliveryOperationsQueryInterface;
use Maatify\EventLogging\DeliveryOperations\Service\DeliveryOperationsRecorder;
use Maatify\EventLogging\DiagnosticsTelemetry\Repository\DiagnosticsTelemetryQueryInterface;
use Maatify\EventLogging\DiagnosticsTelemetry\Service\DiagnosticsTelemetryRecorder;
use Maatify\EventLogging\Facade\EventLoggingProvider;
use Maatify\EventLogging\SecuritySignals\Repository\SecuritySignalsQueryInterface;
use Maatify\EventLogging\SecuritySignals\Service\SecuritySignalsRecorder;
use Maatify\EventLogging\Tests\Support\FakePdo;
use Maatify\EventLogging\Tests\Support\FixedClock;
use Maatify\SharedCommon\Contracts\ClockInterface;
use LogicException;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use stdClass;

#[CoversClass(EventLoggingBindings::class)]
final class EventLoggingBindingsTest extends TestCase
{
    public function testEveryDefinitionResolvesToItsOwnType(): void
    {
        $this->assertSame([
            EventLoggingProvider::class,
            AuthoritativeAuditRecorder::class,
            AuditTrailRecorder::class,
            SecuritySignalsRecorder::class,
            BehaviorTraceRecorder::class,
            DiagnosticsTelemetryRecorder::class,
            DeliveryOperationsRecorder::class,
            AuthoritativeAuditQueryInterface::class,
            AuditTrailQueryInterface::class,
            SecuritySignalsQueryInterface::class,
            BehaviorTraceQueryInterface::class,
            DiagnosticsTelemetryQueryInterface::class,
            DeliveryOperationsQueryInterface::class,
        ], array_keys(EventLoggingBindings::definitions()));

        $container = $this->container(false);
        foreach (array_keys(EventLoggingBindings::definitions()) as $id) {
            $this->assertInstanceOf($id, $container->get($id));
        }
    }

    public function testRecordersComeFromTheSharedProvider(): void
    {
        $container = $this->container(false);
        $provider = $container->get(EventLoggingProvider::class);
        $this->assertInstanceOf(EventLoggingProvider::class, $provider);

        $this->assertSame($provider->authoritativeAudit(), $container->get(AuthoritativeAuditRecorder::class));
        $this->assertSame($provider->auditTrail(), $container->get(AuditTrailRecorder::class));
        $this->assertSame($provider->securitySignals(), $container->get(SecuritySignalsRecorder::class));
        $this->assertSame($provider->behaviorTrace(), $container->get(BehaviorTraceRecorder::class));
        $this->assertSame($provider->diagnosticsTelemetry(), $container->get(DiagnosticsTelemetryRecorder::class));
        $this->assertSame($provider->deliveryOperations(), $container->get(DeliveryOperationsRecorder::class));
    }

    public function testAContainerWithoutGetIsRejected(): void
    {
        $this->expectException(LogicException::class);

        EventLoggingBindings::definitions()[EventLoggingProvider::class](new stdClass());
    }

    public function testTheLoggerIsOptional(): void
    {
        $provider = EventLoggingBindings::definitions()[EventLoggingProvider::class]($this->container(false));

        $this->assertInstanceOf(EventLoggingProvider::class, $provider);
    }

    public function testAFailureToBuildARegisteredLoggerIsNotHidden(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Logger is misconfigured');

        EventLoggingBindings::definitions()[EventLoggingProvider::class]($this->container(true));
    }

    private function container(bool $hasLogger): BindingsContainer
    {
        return new BindingsContainer($hasLogger);
    }
}

final class BindingsContainer
{
    /** @var array<string, object> */
    private array $instances = [];

    public function __construct(private readonly bool $hasLogger)
    {
    }

    public function has(string $id): bool
    {
        return $id !== LoggerInterface::class || $this->hasLogger;
    }

    public function get(string $id): object
    {
        return $this->instances[$id] ??= match ($id) {
            PDO::class => new FakePdo(),
            ClockInterface::class => new FixedClock(),
            LoggerInterface::class => throw new RuntimeException('Logger is misconfigured'),
            default => (EventLoggingBindings::definitions()[$id] ?? throw new LogicException("No definition for $id"))($this),
        };
    }
}
