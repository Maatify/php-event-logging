<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\Adapter;

use DateTimeImmutable;
use Maatify\EventLogging\Adapter\EventLoggingBindings;
use Maatify\EventLogging\AuditTrail\Factory\AuditTrailFactory;
use Maatify\EventLogging\AuditTrail\Repository\AuditTrailAdminQueryInterface;
use Maatify\EventLogging\AuditTrail\Repository\AuditTrailReportInterface;
use Maatify\EventLogging\AuditTrail\Repository\AuditTrailQueryInterface;
use Maatify\EventLogging\AuditTrail\Service\AuditTrailArchiver;
use Maatify\EventLogging\AuditTrail\Service\AuditTrailReader;
use Maatify\EventLogging\AuditTrail\Service\AuditTrailRecorder;
use Maatify\EventLogging\AuthoritativeAudit\Factory\AuthoritativeAuditFactory;
use Maatify\EventLogging\AuthoritativeAudit\Repository\AuthoritativeAuditAdminQueryInterface;
use Maatify\EventLogging\AuthoritativeAudit\Repository\AuthoritativeAuditQueryInterface;
use Maatify\EventLogging\AuthoritativeAudit\Repository\AuthoritativeAuditReportInterface;
use Maatify\EventLogging\AuthoritativeAudit\Service\AuthoritativeAuditOutboxWorker;
use Maatify\EventLogging\AuthoritativeAudit\Service\AuthoritativeAuditReader;
use Maatify\EventLogging\AuthoritativeAudit\Service\AuthoritativeAuditRecorder;
use Maatify\EventLogging\BehaviorTrace\Factory\BehaviorTraceFactory;
use Maatify\EventLogging\BehaviorTrace\Repository\BehaviorTraceAdminQueryInterface;
use Maatify\EventLogging\BehaviorTrace\Repository\BehaviorTraceQueryInterface;
use Maatify\EventLogging\BehaviorTrace\Repository\BehaviorTraceReportInterface;
use Maatify\EventLogging\BehaviorTrace\Service\BehaviorTraceArchiver;
use Maatify\EventLogging\BehaviorTrace\Service\BehaviorTraceReader;
use Maatify\EventLogging\BehaviorTrace\Service\BehaviorTraceRecorder;
use Maatify\EventLogging\DeliveryOperations\Repository\DeliveryOperationsAdminQueryInterface;
use Maatify\EventLogging\DeliveryOperations\Repository\DeliveryOperationsQueryInterface;
use Maatify\EventLogging\DeliveryOperations\Repository\DeliveryOperationsReportInterface;
use Maatify\EventLogging\DeliveryOperations\Service\DeliveryOperationsReader;
use Maatify\EventLogging\DeliveryOperations\Service\DeliveryOperationsRecorder;
use Maatify\EventLogging\DiagnosticsTelemetry\Repository\DiagnosticsTelemetryAdminQueryInterface;
use Maatify\EventLogging\DiagnosticsTelemetry\Repository\DiagnosticsTelemetryQueryInterface;
use Maatify\EventLogging\DiagnosticsTelemetry\Repository\DiagnosticsTelemetryReportInterface;
use Maatify\EventLogging\DiagnosticsTelemetry\Service\DiagnosticsTelemetryReader;
use Maatify\EventLogging\DiagnosticsTelemetry\Service\DiagnosticsTelemetryRecorder;
use Maatify\EventLogging\Facade\EventLoggingProvider;
use Maatify\EventLogging\Facade\EventReadingProvider;
use Maatify\EventLogging\SecuritySignals\Repository\SecuritySignalsAdminQueryInterface;
use Maatify\EventLogging\SecuritySignals\Repository\SecuritySignalsQueryInterface;
use Maatify\EventLogging\SecuritySignals\Repository\SecuritySignalsReportInterface;
use Maatify\EventLogging\SecuritySignals\Service\SecuritySignalsReader;
use Maatify\EventLogging\SecuritySignals\Service\SecuritySignalsRecorder;
use Maatify\EventLogging\Tests\Support\FakePdo;
use Maatify\EventLogging\Tests\Support\FixedClock;
use Maatify\EventLogging\Tests\Support\SpyLogger;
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
            EventReadingProvider::class,
            AuthoritativeAuditReader::class,
            AuditTrailReader::class,
            SecuritySignalsReader::class,
            BehaviorTraceReader::class,
            DiagnosticsTelemetryReader::class,
            DeliveryOperationsReader::class,
            AuthoritativeAuditOutboxWorker::class,
            AuditTrailArchiver::class,
            BehaviorTraceArchiver::class,
            AuthoritativeAuditAdminQueryInterface::class,
            AuthoritativeAuditReportInterface::class,
            AuditTrailAdminQueryInterface::class,
            AuditTrailReportInterface::class,
            SecuritySignalsAdminQueryInterface::class,
            SecuritySignalsReportInterface::class,
            BehaviorTraceAdminQueryInterface::class,
            BehaviorTraceReportInterface::class,
            DiagnosticsTelemetryAdminQueryInterface::class,
            DiagnosticsTelemetryReportInterface::class,
            DeliveryOperationsAdminQueryInterface::class,
            DeliveryOperationsReportInterface::class,
        ], array_keys(EventLoggingBindings::definitions()));

        $container = $this->container(false);
        foreach (array_keys(EventLoggingBindings::definitions()) as $id) {
            $this->assertInstanceOf($id, $container->get($id));
        }
    }

    public function testTheOutboxWorkerHasTheDefaultSettingsOfItsFactory(): void
    {
        $container = $this->container(false);
        $pdo = $container->get(PDO::class);
        $clock = $container->get(ClockInterface::class);
        $this->assertInstanceOf(PDO::class, $pdo);
        $this->assertInstanceOf(ClockInterface::class, $clock);

        $this->assertEquals(AuthoritativeAuditFactory::createOutboxWorker($pdo, $clock), $container->get(AuthoritativeAuditOutboxWorker::class));
    }

    public function testTheArchiversUseTheConnectionAndTheClockOfTheHost(): void
    {
        $container = new BindingsContainer(false, clock: new FixedClock(new DateTimeImmutable('2031-05-06T07:08:09.000010+00:00')));
        $pdo = $container->get(PDO::class);
        $clock = $container->get(ClockInterface::class);
        $this->assertInstanceOf(PDO::class, $pdo);
        $this->assertInstanceOf(ClockInterface::class, $clock);

        $this->assertEquals(AuditTrailFactory::createArchiver($pdo, $clock), $container->get(AuditTrailArchiver::class));
        $this->assertEquals(BehaviorTraceFactory::createArchiver($pdo, $clock), $container->get(BehaviorTraceArchiver::class));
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

    public function testTheReadingProviderHasTheReadersOfTheContainer(): void
    {
        $container = $this->container(false);
        $provider = $container->get(EventReadingProvider::class);
        $this->assertInstanceOf(EventReadingProvider::class, $provider);

        $this->assertSame($provider->authoritativeAudit(), $container->get(AuthoritativeAuditReader::class));
        $this->assertSame($provider->auditTrail(), $container->get(AuditTrailReader::class));
        $this->assertSame($provider->securitySignals(), $container->get(SecuritySignalsReader::class));
        $this->assertSame($provider->behaviorTrace(), $container->get(BehaviorTraceReader::class));
        $this->assertSame($provider->diagnosticsTelemetry(), $container->get(DiagnosticsTelemetryReader::class));
        $this->assertSame($provider->deliveryOperations(), $container->get(DeliveryOperationsReader::class));
    }

    public function testEveryRecorderUsesTheClockOfTheHost(): void
    {
        $container = new BindingsContainer(false, clock: new FixedClock(new DateTimeImmutable('2031-05-06T07:08:09.000010+00:00')));
        $provider = $container->get(EventLoggingProvider::class);
        $pdo = $container->get(PDO::class);
        $this->assertInstanceOf(EventLoggingProvider::class, $provider);
        $this->assertInstanceOf(FakePdo::class, $pdo);

        $provider->authoritativeAudit()->record('update', 'LOW', 'USER', 1, 'doc', 1, [], 'corr');
        $provider->auditTrail()->record('view', 'USER', 1, 'doc', 1);
        $provider->securitySignals()->record('login', 'INFO', 'USER', 1);
        $provider->behaviorTrace()->record('update', 'USER');
        $provider->diagnosticsTelemetry()->record('boot', 'INFO', 'USER');
        $provider->deliveryOperations()->record('email', 'send', 'sent');

        // AuthoritativeAudit writes to the outbox and to the queue of its worker.
        $this->assertCount(7, $pdo->statements);
        foreach ($pdo->statements as $query => $statement) {
            $this->assertContains('2031-05-06 07:08:09.000010', [...$statement->executedParams, ...$statement->boundValues], $query);
        }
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

    public function testARegisteredLoggerReceivesTheReports(): void
    {
        $logger = new SpyLogger();
        $container = $this->container(true, $logger);
        $provider = EventLoggingBindings::definitions()[EventLoggingProvider::class]($container);
        $this->assertInstanceOf(EventLoggingProvider::class, $provider);

        $provider->behaviorTrace()->record('', 'USER');

        $this->assertSame(['error'], array_column($logger->logs, 'level'));
    }

    public function testAContainerWithoutHasIsAskedForTheLogger(): void
    {
        $logger = new SpyLogger();
        $container = new class ($logger) {
            public function __construct(private readonly LoggerInterface $logger) {}

            public function get(string $id): object
            {
                return match ($id) {
                    PDO::class => new FakePdo(),
                    ClockInterface::class => new FixedClock(),
                    default => $this->logger,
                };
            }
        };
        $provider = EventLoggingBindings::definitions()[EventLoggingProvider::class]($container);
        $this->assertInstanceOf(EventLoggingProvider::class, $provider);

        $provider->behaviorTrace()->record('', 'USER');

        $this->assertSame(['error'], array_column($logger->logs, 'level'));
    }

    public function testAnEntryThatIsNotALoggerIsIgnored(): void
    {
        $provider = EventLoggingBindings::definitions()[EventLoggingProvider::class]($this->container(true, new stdClass()));

        $this->assertInstanceOf(EventLoggingProvider::class, $provider);
    }

    private function container(bool $hasLogger, ?object $logger = null): BindingsContainer
    {
        return new BindingsContainer($hasLogger, $logger);
    }
}

/** Container of a host that uses the package definitions and shares every entry. */
final class BindingsContainer
{
    /** @var array<string, object> */
    private array $instances = [];

    public function __construct(private readonly bool $hasLogger, private readonly ?object $logger = null, private readonly ClockInterface $clock = new FixedClock()) {}

    public function has(string $id): bool
    {
        return $id !== LoggerInterface::class || $this->hasLogger;
    }

    public function get(string $id): object
    {
        return $this->instances[$id] ??= match ($id) {
            PDO::class => new FakePdo(),
            ClockInterface::class => $this->clock,
            LoggerInterface::class => $this->logger ?? throw new RuntimeException('Logger is misconfigured'),
            default => (EventLoggingBindings::definitions()[$id] ?? throw new LogicException("No definition for $id"))($this),
        };
    }
}
