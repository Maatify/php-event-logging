<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\Factory;

use Closure;
use Maatify\EventLogging\AuditTrail\Factory\AuditTrailFactory;
use Maatify\EventLogging\AuditTrail\Service\AuditTrailPolicyInterface;
use Maatify\EventLogging\AuthoritativeAudit\Exception\AuthoritativeAuditStorageException;
use Maatify\EventLogging\AuthoritativeAudit\Factory\AuthoritativeAuditFactory;
use Maatify\EventLogging\AuthoritativeAudit\Service\AuthoritativeAuditPolicyInterface;
use Maatify\EventLogging\BehaviorTrace\Factory\BehaviorTraceFactory;
use Maatify\EventLogging\BehaviorTrace\Service\BehaviorTracePolicyInterface;
use Maatify\EventLogging\DeliveryOperations\Factory\DeliveryOperationsFactory;
use Maatify\EventLogging\DeliveryOperations\Service\DeliveryOperationsPolicyInterface;
use Maatify\EventLogging\DiagnosticsTelemetry\Factory\DiagnosticsTelemetryFactory;
use Maatify\EventLogging\DiagnosticsTelemetry\Service\DiagnosticsTelemetryPolicyInterface;
use Maatify\EventLogging\Facade\EventLoggingProvider;
use Maatify\EventLogging\Factory\EventLoggingProviderFactory;
use Maatify\EventLogging\SecuritySignals\Factory\SecuritySignalsFactory;
use Maatify\EventLogging\SecuritySignals\Service\SecuritySignalsPolicyInterface;
use Maatify\EventLogging\Tests\Support\FakePdo;
use Maatify\EventLogging\Tests\Support\FixedClock;
use Maatify\EventLogging\Tests\Support\SpyLogger;
use Maatify\EventLogging\Tests\Support\ThrowingPdo;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionMethod;

#[CoversClass(AuditTrailFactory::class)]
#[CoversClass(AuthoritativeAuditFactory::class)]
#[CoversClass(BehaviorTraceFactory::class)]
#[CoversClass(DeliveryOperationsFactory::class)]
#[CoversClass(DiagnosticsTelemetryFactory::class)]
#[CoversClass(SecuritySignalsFactory::class)]
#[CoversClass(EventLoggingProviderFactory::class)]
#[CoversClass(EventLoggingProvider::class)]
final class DomainFactoryTest extends TestCase
{
    /** @param Closure(PDO, ?LoggerInterface): void $record */
    #[DataProvider('entryPoints')]
    public function testEveryEntryPointWritesToItsOwnTableWithTheHostClock(string $table, Closure $record): void
    {
        $pdo = new FakePdo();
        $logger = new SpyLogger();

        $record($pdo, $logger);

        $this->assertSame([], $logger->logs);
        // AuthoritativeAudit also adds the event to the queue of the outbox worker.
        $this->assertCount(str_contains($table, 'authoritative') ? 2 : 1, $pdo->statements);
        $statement = $pdo->lastStatement;
        $this->assertNotNull($statement);
        $this->assertMatchesRegularExpression("/INSERT INTO\\s+`?{$table}`?\\s/", $statement->queryString);
        $this->assertContains('2023-01-01 12:00:00.000000', [...$statement->executedParams, ...$statement->boundValues]);
    }

    /** @param Closure(PDO, ?LoggerInterface): void $record */
    #[DataProvider('entryPoints')]
    public function testEveryEntryPointKeepsTheFailureBoundaryOfItsDomain(string $table, Closure $record): void
    {
        $logger = new SpyLogger();

        if (str_contains($table, 'authoritative')) {
            $this->expectException(AuthoritativeAuditStorageException::class);
            $record(new ThrowingPdo(), $logger);

            return;
        }

        $record(new ThrowingPdo(), $logger);
        $this->assertSame(['error'], array_column($logger->logs, 'level'));

        $record(new ThrowingPdo(), null);
        $this->assertCount(1, $logger->logs);
    }

    /** @return iterable<string, array{string, Closure(PDO, ?LoggerInterface): void}> */
    public static function entryPoints(): iterable
    {
        $clock = new FixedClock();
        $provider = static fn(PDO $pdo, ?LoggerInterface $logger): EventLoggingProvider => EventLoggingProviderFactory::createDefault($pdo, $clock, $logger);

        $table = 'maa_event_logging_authoritative_audit_outbox';
        yield 'AuthoritativeAuditFactory' => [$table, static function (PDO $pdo) use ($clock): void {
            AuthoritativeAuditFactory::create($pdo, $clock)->record('update', 'HIGH', 'ADMIN', 1, 'doc', 1, [], 'c');
        }];
        yield 'provider authoritativeAudit' => [$table, static function (PDO $pdo, ?LoggerInterface $logger) use ($provider): void {
            $provider($pdo, $logger)->authoritativeAudit()->record('update', 'HIGH', 'ADMIN', 1, 'doc', 1, [], 'c');
        }];

        $table = 'maa_event_logging_audit_trail';
        yield 'AuditTrailFactory' => [$table, static function (PDO $pdo, ?LoggerInterface $logger) use ($clock): void {
            AuditTrailFactory::create($pdo, $clock, $logger)->record('view', 'USER', 1, 'doc', 1);
        }];
        yield 'provider auditTrail' => [$table, static function (PDO $pdo, ?LoggerInterface $logger) use ($provider): void {
            $provider($pdo, $logger)->auditTrail()->record('view', 'USER', 1, 'doc', 1);
        }];

        $table = 'maa_event_logging_security_signals';
        yield 'SecuritySignalsFactory' => [$table, static function (PDO $pdo, ?LoggerInterface $logger) use ($clock): void {
            SecuritySignalsFactory::create($pdo, $clock, $logger)->record('login', 'WARNING', 'USER', 1);
        }];
        yield 'provider securitySignals' => [$table, static function (PDO $pdo, ?LoggerInterface $logger) use ($provider): void {
            $provider($pdo, $logger)->securitySignals()->record('login', 'WARNING', 'USER', 1);
        }];

        $table = 'maa_event_logging_behavior_trace';
        yield 'BehaviorTraceFactory' => [$table, static function (PDO $pdo, ?LoggerInterface $logger) use ($clock): void {
            BehaviorTraceFactory::create($pdo, $clock, $logger)->record('update', 'USER', 1);
        }];
        yield 'provider behaviorTrace' => [$table, static function (PDO $pdo, ?LoggerInterface $logger) use ($provider): void {
            $provider($pdo, $logger)->behaviorTrace()->record('update', 'USER', 1);
        }];

        $table = 'maa_event_logging_diagnostics_telemetry';
        yield 'DiagnosticsTelemetryFactory' => [$table, static function (PDO $pdo, ?LoggerInterface $logger) use ($clock): void {
            DiagnosticsTelemetryFactory::create($pdo, $clock, $logger)->record('miss', 'INFO', 'SYSTEM');
        }];
        yield 'provider diagnosticsTelemetry' => [$table, static function (PDO $pdo, ?LoggerInterface $logger) use ($provider): void {
            $provider($pdo, $logger)->diagnosticsTelemetry()->record('miss', 'INFO', 'SYSTEM');
        }];

        $table = 'maa_event_logging_delivery_operations';
        yield 'DeliveryOperationsFactory' => [$table, static function (PDO $pdo, ?LoggerInterface $logger) use ($clock): void {
            DeliveryOperationsFactory::create($pdo, $clock, $logger)->record('email', 'notification', 'queued');
        }];
        yield 'provider deliveryOperations' => [$table, static function (PDO $pdo, ?LoggerInterface $logger) use ($provider): void {
            $provider($pdo, $logger)->deliveryOperations()->record('email', 'notification', 'queued');
        }];
    }

    /** @param class-string $factory */
    #[DataProvider('domainFactories')]
    public function testADomainFactoryBuildsOnlyTheServicesOfItsDomain(string $factory): void
    {
        $methods = (new ReflectionClass($factory))->getMethods(ReflectionMethod::IS_PUBLIC);

        $expected = ['create', 'createReader'];
        if ($factory === AuthoritativeAuditFactory::class) {
            $expected[] = 'createOutboxWorker';
        }
        if (in_array($factory, [AuditTrailFactory::class, BehaviorTraceFactory::class], true)) {
            $expected[] = 'createArchiver';
        }
        $this->assertSame($expected, array_column($methods, 'name'));
    }

    /** @return iterable<string, array{class-string}> */
    public static function domainFactories(): iterable
    {
        yield 'AuthoritativeAudit' => [AuthoritativeAuditFactory::class];
        yield 'AuditTrail' => [AuditTrailFactory::class];
        yield 'SecuritySignals' => [SecuritySignalsFactory::class];
        yield 'BehaviorTrace' => [BehaviorTraceFactory::class];
        yield 'DiagnosticsTelemetry' => [DiagnosticsTelemetryFactory::class];
        yield 'DeliveryOperations' => [DeliveryOperationsFactory::class];
    }

    public function testEveryFactoryUsesTheHostPolicy(): void
    {
        $pdo = new FakePdo();
        $clock = new FixedClock();
        $data = ['a' => 1];

        $policy = $this->createMock(AuthoritativeAuditPolicyInterface::class);
        $policy->method('normalizeActorType')->willReturn('HOST');
        $policy->expects($this->once())->method('validatePayload')->willReturn(true);
        AuthoritativeAuditFactory::create($pdo, $clock, $policy)->record('update', 'HIGH', 'ADMIN', 1, 'doc', 1, $data, 'c');

        $policy = $this->createMock(AuditTrailPolicyInterface::class);
        $policy->expects($this->once())->method('validateMetadataSize')->willReturn(true);
        AuditTrailFactory::create($pdo, $clock, null, $policy)->record('view', 'USER', 1, 'doc', 1, metadata: $data);

        $policy = $this->createMock(SecuritySignalsPolicyInterface::class);
        $policy->expects($this->once())->method('validateMetadataSize')->willReturn(true);
        SecuritySignalsFactory::create($pdo, $clock, null, $policy)->record('login', 'WARNING', 'USER', 1, metadata: $data);

        $policy = $this->createMock(BehaviorTracePolicyInterface::class);
        $policy->expects($this->once())->method('validateMetadataSize')->willReturn(true);
        BehaviorTraceFactory::create($pdo, $clock, null, $policy)->record('update', 'USER', 1, metadata: $data);

        $policy = $this->createMock(DiagnosticsTelemetryPolicyInterface::class);
        $policy->expects($this->once())->method('validateMetadataSize')->willReturn(true);
        DiagnosticsTelemetryFactory::create($pdo, $clock, null, $policy)->record('miss', 'INFO', 'SYSTEM', metadata: $data);

        $policy = $this->createMock(DeliveryOperationsPolicyInterface::class);
        $policy->expects($this->once())->method('validateMetadataSize')->willReturn(true);
        DeliveryOperationsFactory::create($pdo, $clock, null, $policy)->record('email', 'notification', 'queued', metadata: $data);
    }
}
