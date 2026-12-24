<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\Recorder;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Maatify\EventLogging\AuditTrail\Factory\AuditTrailFactory;
use Maatify\EventLogging\AuditTrail\Service\AuditTrailPolicyInterface;
use Maatify\EventLogging\AuthoritativeAudit\Factory\AuthoritativeAuditFactory;
use Maatify\EventLogging\AuthoritativeAudit\Service\AuthoritativeAuditPolicyInterface;
use Maatify\EventLogging\BehaviorTrace\Factory\BehaviorTraceFactory;
use Maatify\EventLogging\BehaviorTrace\Service\BehaviorTracePolicyInterface;
use Maatify\EventLogging\DeliveryOperations\Factory\DeliveryOperationsFactory;
use Maatify\EventLogging\DeliveryOperations\Service\DeliveryOperationsPolicyInterface;
use Maatify\EventLogging\DiagnosticsTelemetry\Factory\DiagnosticsTelemetryFactory;
use Maatify\EventLogging\DiagnosticsTelemetry\Service\DiagnosticsTelemetryPolicyInterface;
use Maatify\EventLogging\SecuritySignals\Factory\SecuritySignalsFactory;
use Maatify\EventLogging\SecuritySignals\Service\SecuritySignalsPolicyInterface;
use Maatify\EventLogging\Tests\Support\FakePdo;
use Maatify\EventLogging\Tests\Support\FixedClock;
use Maatify\EventLogging\Tests\Support\SpyLogger;
use Maatify\SharedCommon\Contracts\ClockInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/** Failures that happen before the event reaches the writer. */
#[CoversNothing]
final class RecorderFailureBoundaryTest extends TestCase
{
    /** @param Closure(FakePdo, ClockInterface, ?LoggerInterface, string): void $record */
    #[DataProvider('failOpenDomains')]
    public function testAnInvalidEventIsReportedAndNotStored(Closure $record, string $message, string $reason): void
    {
        $pdo = new FakePdo();
        $logger = new SpyLogger();

        $record($pdo, new FixedClock(), $logger, ' ');
        $record($pdo, new FixedClock(), null, ' ');

        $this->assertSame([], $pdo->statements);
        $this->assertSame([['level' => 'error', 'message' => $message, 'context' => ['exception' => $reason]]], $logger->logs);
    }

    /** @param Closure(FakePdo, ClockInterface, ?LoggerInterface, string): void $record */
    #[DataProvider('failOpenDomains')]
    public function testAFailingClockIsReportedAndNotThrown(Closure $record, string $message): void
    {
        $pdo = new FakePdo();
        $logger = new SpyLogger();

        $record($pdo, $this->failingClock(), $logger, 'text');
        $record($pdo, $this->failingClock(), null, 'text');

        $this->assertSame([], $pdo->statements);
        $this->assertReported($message, 'No time', $logger);
    }

    /** @return iterable<string, array{Closure(FakePdo, ClockInterface, ?LoggerInterface, string): void, string, string}> */
    public static function failOpenDomains(): iterable
    {
        yield 'AuditTrail' => [
            static fn(FakePdo $pdo, ClockInterface $clock, ?LoggerInterface $logger, string $text) => AuditTrailFactory::create($pdo, $clock, $logger)->record($text, 'USER', 1, 'doc', 1),
            'AuditTrail logging failed',
            'Audit trail event key must not be empty.',
        ];
        yield 'SecuritySignals' => [
            static fn(FakePdo $pdo, ClockInterface $clock, ?LoggerInterface $logger, string $text) => SecuritySignalsFactory::create($pdo, $clock, $logger)->record($text, 'INFO', 'USER', 1),
            'SecuritySignals logging failed',
            'Security signal type must not be empty.',
        ];
        yield 'BehaviorTrace' => [
            static fn(FakePdo $pdo, ClockInterface $clock, ?LoggerInterface $logger, string $text) => BehaviorTraceFactory::create($pdo, $clock, $logger)->record($text, 'USER'),
            'Behavior trace logging failed',
            'Behavior trace action must not be empty.',
        ];
        yield 'DiagnosticsTelemetry' => [
            static fn(FakePdo $pdo, ClockInterface $clock, ?LoggerInterface $logger, string $text) => DiagnosticsTelemetryFactory::create($pdo, $clock, $logger)->record($text, 'INFO', 'USER'),
            'Telemetry logging failed',
            'Diagnostics telemetry event key must not be empty.',
        ];
        yield 'DeliveryOperations' => [
            static fn(FakePdo $pdo, ClockInterface $clock, ?LoggerInterface $logger, string $text) => DeliveryOperationsFactory::create($pdo, $clock, $logger)->record($text, 'send', 'sent'),
            'DeliveryOperations logging failed',
            'Delivery operation channel must not be empty.',
        ];
    }

    public function testAFailingPolicyIsReportedAndNotThrown(): void
    {
        $clock = new FixedClock();
        $domains = [
            'AuditTrail logging failed' => fn(FakePdo $pdo, SpyLogger $logger) => AuditTrailFactory::create($pdo, $clock, $logger, $this->failing(AuditTrailPolicyInterface::class))->record('view', 'USER', 1, 'doc', 1),
            'SecuritySignals logging failed' => fn(FakePdo $pdo, SpyLogger $logger) => SecuritySignalsFactory::create($pdo, $clock, $logger, $this->failing(SecuritySignalsPolicyInterface::class))->record('login', 'INFO', 'USER', 1),
            'Behavior trace logging failed' => fn(FakePdo $pdo, SpyLogger $logger) => BehaviorTraceFactory::create($pdo, $clock, $logger, $this->failing(BehaviorTracePolicyInterface::class))->record('update', 'USER'),
            'Telemetry logging failed' => fn(FakePdo $pdo, SpyLogger $logger) => DiagnosticsTelemetryFactory::create($pdo, $clock, $logger, $this->failing(DiagnosticsTelemetryPolicyInterface::class))->record('boot', 'INFO', 'USER'),
            'DeliveryOperations logging failed' => fn(FakePdo $pdo, SpyLogger $logger) => DeliveryOperationsFactory::create($pdo, $clock, $logger, $this->failing(DeliveryOperationsPolicyInterface::class))->record('email', 'send', 'sent', actorType: 'USER'),
        ];

        foreach ($domains as $message => $record) {
            $pdo = new FakePdo();
            $logger = new SpyLogger();
            $record($pdo, $logger);

            $this->assertSame([], $pdo->statements, $message);
            $this->assertReported($message, 'No policy', $logger);
        }
    }

    public function testAuthoritativeAuditPassesHostFailuresToTheCallerUnchanged(): void
    {
        $pdo = new FakePdo();
        $policy = $this->failing(AuthoritativeAuditPolicyInterface::class);
        $recorders = [
            'No time' => AuthoritativeAuditFactory::create($pdo, $this->failingClock()),
            'No policy' => AuthoritativeAuditFactory::create($pdo, new FixedClock(), $policy),
        ];

        foreach ($recorders as $reason => $recorder) {
            try {
                $recorder->record('update', 'doc', 1, 'HIGH', 'ADMIN', 1, [], 'corr');
                $this->fail('AuthoritativeAudit must fail closed.');
            } catch (RuntimeException $exception) {
                $this->assertSame([RuntimeException::class, $reason], [$exception::class, $exception->getMessage()]);
            }
        }
        $this->assertSame([], $pdo->statements);
    }

    private function assertReported(string $message, string $reason, SpyLogger $logger): void
    {
        $this->assertCount(1, $logger->logs, $message);
        $this->assertSame(['error', $message], [$logger->logs[0]['level'], $logger->logs[0]['message']]);
        $this->assertSame($reason, $logger->logs[0]['context']['exception'] ?? null, $message);
    }

    private function failingClock(): ClockInterface
    {
        return new class implements ClockInterface {
            public function now(): DateTimeImmutable
            {
                throw new RuntimeException('No time');
            }

            public function getTimezone(): DateTimeZone
            {
                return new DateTimeZone('UTC');
            }
        };
    }

    /**
     * @template T of object
     * @param class-string<T> $interface
     * @return T
     */
    private function failing(string $interface): object
    {
        $stub = $this->createStub($interface);
        $stub->method($this->anything())->willThrowException(new RuntimeException('No policy'));

        return $stub;
    }
}
