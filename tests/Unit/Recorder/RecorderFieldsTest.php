<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\Recorder;

use DateTimeImmutable;
use Maatify\EventLogging\AuditTrail\DTO\AuditTrailRecordDTO;
use Maatify\EventLogging\AuditTrail\Repository\AuditTrailWriterInterface;
use Maatify\EventLogging\AuditTrail\Service\AuditTrailPolicyInterface;
use Maatify\EventLogging\AuditTrail\Service\AuditTrailRecorder;
use Maatify\EventLogging\AuthoritativeAudit\Repository\AuthoritativeAuditOutboxWriterInterface;
use Maatify\EventLogging\AuthoritativeAudit\Service\AuthoritativeAuditRecorder;
use Maatify\EventLogging\Factory\EventLoggingProviderFactory;
use Maatify\EventLogging\SecuritySignals\DTO\SecuritySignalRecordDTO;
use Maatify\EventLogging\SecuritySignals\Repository\SecuritySignalsWriterInterface;
use Maatify\EventLogging\SecuritySignals\Service\SecuritySignalsPolicyInterface;
use Maatify\EventLogging\SecuritySignals\Service\SecuritySignalsRecorder;
use Maatify\EventLogging\Tests\Support\CountingFailingPdo;
use Maatify\EventLogging\Tests\Support\FixedClock;
use Maatify\EventLogging\Tests\Support\RecordedEvents;
use Maatify\EventLogging\Tests\Support\SpyLogger;
use Maatify\SharedCommon\Contracts\ClockInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

/** What each recorder hands to its writer, and what it reports, through both of its methods. */
#[CoversNothing]
final class RecorderFieldsTest extends TestCase
{
    private const array METHODS = ['record', 'recordCommand'];

    /**
     * @param class-string $recorder
     * @param class-string $command
     * @param class-string $writer
     * @param array<string, array{mixed, mixed}> $fields
     */
    #[DataProviderExternal(RecordedEvents::class, 'all')]
    public function testEveryFieldReachesTheWriterAndFitsItsColumn(string $recorder, string $command, string $writer, string $table, array $fields): void
    {
        $time = new DateTimeImmutable('2030-05-06T07:08:09.000010+00:00');
        $expected = [...array_map(static fn(array $field): mixed => $field[1], $fields), isset($fields['payload']) ? 'createdAt' : 'occurredAt' => $time];
        ksort($expected);

        foreach (self::METHODS as $method) {
            $stored = $this->store($recorder, $command, $writer, $method, array_map(static fn(array $field): mixed => $field[0], $fields), $time);
            ksort($stored);
            $this->assertSame($expected, $stored, $method);
        }
    }

    /**
     * @param class-string $recorder
     * @param class-string $command
     * @param class-string $writer
     * @param array<string, array{mixed, mixed}> $fields
     */
    #[DataProviderExternal(RecordedEvents::class, 'failOpen')]
    public function testFieldsThatTheHostLeavesOutStayEmpty(string $recorder, string $command, string $writer, string $table, array $fields): void
    {
        $given = [];
        $expected = [];
        foreach ((new \ReflectionMethod($command, '__construct'))->getParameters() as $parameter) {
            $name = $parameter->getName();
            if ($parameter->isOptional()) {
                $expected[$name] = $parameter->getDefaultValue();
            } elseif ($parameter->allowsNull()) {
                $given[$name] = $expected[$name] = null;
            } else {
                [$given[$name], $expected[$name]] = $fields[$name];
            }
        }

        foreach (self::METHODS as $method) {
            $stored = $this->store($recorder, $command, $writer, $method, $given, new DateTimeImmutable('2030-01-01'));
            unset($stored['metadata'], $stored['occurredAt'], $expected['metadata']);
            ksort($stored);
            ksort($expected);
            $this->assertSame($expected, $stored, $method);
        }
    }

    /**
     * @param class-string $recorder
     * @param class-string $command
     * @param class-string $writer
     * @param array<string, mixed> $arguments
     * @param array<string, mixed> $context
     */
    #[DataProvider('reports')]
    public function testAFailedWriteIsReportedOnceAndNotRetried(string $recorder, string $command, string $writer, array $arguments, string $message, array $context): void
    {
        foreach (self::METHODS as $method) {
            foreach ([new SpyLogger(), null] as $logger) {
                $failing = $this->createMock($writer);
                $failing->expects($this->once())->method('write')->willThrowException(new RuntimeException('Disk full'));

                $this->call(new $recorder($failing, new FixedClock(), $logger), $command, $method, $arguments);

                if ($logger !== null) {
                    // Whether DeliveryOperations should report a trace is an open question of issue #24.
                    unset($logger->logs[0]['context']['trace']);
                    $this->assertEquals([['level' => 'error', 'message' => $message, 'context' => ['exception' => 'Disk full', ...$context]]], $logger->logs, $method);
                }
            }
        }
    }

    /**
     * @param class-string $recorder
     * @param class-string $command
     * @param class-string $writer
     * @param array<string, mixed> $arguments
     */
    #[DataProvider('reports')]
    public function testAFailingClockIsReportedByBothMethods(string $recorder, string $command, string $writer, array $arguments, string $message): void
    {
        $clock = $this->createStub(ClockInterface::class);
        $clock->method('now')->willThrowException(new RuntimeException('No time'));

        foreach (self::METHODS as $method) {
            foreach ([new SpyLogger(), null] as $logger) {
                $unused = $this->createMock($writer);
                $unused->expects($this->never())->method('write');

                $this->call(new $recorder($unused, $clock, $logger), $command, $method, $arguments);

                if ($logger !== null) {
                    $this->assertCount(1, $logger->logs, $method);
                    $this->assertSame(['error', $message, 'No time'], [$logger->logs[0]['level'], $logger->logs[0]['message'], $logger->logs[0]['context']['exception']], $method);
                }
            }
        }
    }

    public function testLongTextFromAHostPolicyFitsItsColumn(): void
    {
        $auditPolicy = $this->createStub(AuditTrailPolicyInterface::class);
        $auditPolicy->method('normalizeActorType')->willReturn(str_repeat('A', 33));
        $audit = $this->createMock(AuditTrailWriterInterface::class);
        $audit->expects($this->once())->method('write')
            ->with($this->callback(static fn(AuditTrailRecordDTO $record): bool => $record->actorType === str_repeat('A', 32)));
        (new AuditTrailRecorder($audit, new FixedClock(), null, $auditPolicy))->record('view', 'USER', 1, 'doc', 1);

        $signalPolicy = $this->createStub(SecuritySignalsPolicyInterface::class);
        $signalPolicy->method('normalizeActorType')->willReturn(str_repeat('A', 33));
        $signalPolicy->method('normalizeSeverity')->willReturn(str_repeat('S', 17));
        $signals = $this->createMock(SecuritySignalsWriterInterface::class);
        $signals->expects($this->once())->method('write')
            ->with($this->callback(static fn(SecuritySignalRecordDTO $record): bool => [$record->actorType, $record->severity] === [str_repeat('A', 32), str_repeat('S', 16)]))
            ->willThrowException(new RuntimeException('Disk full'));
        $logger = new SpyLogger();
        (new SecuritySignalsRecorder($signals, new FixedClock(), $logger, $signalPolicy))->record(str_repeat('ع', 101), str_repeat('ص', 17), 'USER', 1);

        $this->assertSame([
            ['signal_type' => str_repeat('ع', 100), 'severity' => str_repeat('ص', 16), 'recorded_severity' => str_repeat('S', 16)],
            ['signal_type' => str_repeat('ع', 100), 'exception' => 'Disk full'],
        ], array_column($logger->logs, 'context'));
    }

    public function testAuthoritativeAuditDoesNotRetryAFailedWrite(): void
    {
        $writer = $this->createMock(AuthoritativeAuditOutboxWriterInterface::class);
        $writer->expects($this->once())->method('write')->willThrowException(new RuntimeException('Disk full'));

        $this->expectExceptionMessage('Disk full');
        (new AuthoritativeAuditRecorder($writer, new FixedClock()))->record('update', 'doc', 1, 'LOW', str_repeat('A', 32), 1, [], 'corr');
    }

    /**
     * @param class-string $recorder
     * @param class-string $command
     * @param class-string $writer
     * @param array<string, mixed> $arguments
     * @param array<string, mixed> $context
     */
    #[DataProvider('reports')]
    public function testMetadataThatIsTooLargeIsReportedWithItsSize(string $recorder, string $command, string $writer, array $arguments, string $message, array $context, string $warning): void
    {
        $logger = new SpyLogger();

        $this->call(new $recorder($this->createStub($writer), new FixedClock(), $logger), $command, 'record', [...$arguments, 'metadata' => ['n' => str_repeat('x', 70_000)]]);

        $this->assertEquals([['level' => 'warning', 'message' => $warning, 'context' => ['size' => 70_008, ...$context]]], $logger->logs);
    }

    /** @return iterable<string, array{class-string, class-string, class-string, array<string, mixed>, string, array<string, mixed>, string}> */
    public static function reports(): iterable
    {
        $events = [
            'AuditTrail' => [['eventKey' => 'view', 'actorType' => 'USER', 'actorId' => 1, 'entityType' => 'doc', 'entityId' => 1], 'AuditTrail logging failed', ['event_key' => 'view'], 'AuditTrail metadata exceeded limit. Dropping metadata.'],
            'SecuritySignals' => [['signalType' => 'login', 'severity' => 'INFO', 'actorType' => 'USER', 'actorId' => 1], 'SecuritySignals logging failed', ['signal_type' => 'login'], 'SecuritySignals metadata exceeded limit. Dropping metadata.'],
            'BehaviorTrace' => [['action' => 'update', 'actorType' => 'USER'], 'Behavior trace logging failed', ['action' => 'update'], 'Behavior trace metadata exceeded limit. Dropping metadata.'],
            'DiagnosticsTelemetry' => [['eventKey' => 'boot', 'severity' => 'INFO', 'actorType' => 'USER'], 'Telemetry logging failed', ['event_key' => 'boot'], 'Telemetry metadata exceeded limit. Dropping metadata.'],
            'DeliveryOperations' => [['channel' => 'email', 'operationType' => 'send', 'status' => 'sent'], 'DeliveryOperations logging failed', [], 'DeliveryOperations metadata too large'],
        ];
        foreach (RecordedEvents::failOpen() as $domain => $event) {
            yield $domain => [$event['recorder'], $event['command'], $event['writer'], ...$events[$domain]];
        }
    }

    public function testAFailedStatementIsExecutedOnlyOnce(): void
    {
        $pdo = new CountingFailingPdo();
        $provider = EventLoggingProviderFactory::createDefault($pdo, new FixedClock());

        $provider->auditTrail()->record('view', 'USER', 1, 'doc', 1);
        $provider->securitySignals()->record('login', 'INFO', 'USER', 1);
        $provider->behaviorTrace()->record('update', 'USER');
        $provider->diagnosticsTelemetry()->record('boot', 'INFO', 'USER');
        $provider->deliveryOperations()->record('email', 'send', 'sent');
        $this->assertSame(5, $pdo->executions);

        try {
            $provider->authoritativeAudit()->record('update', 'doc', 1, 'LOW', 'USER', 1, [], 'corr');
            $this->fail('Expected the failure to reach the caller.');
        } catch (Throwable) {
            $this->assertSame(6, $pdo->executions);
        }
    }

    /**
     * Records one event and returns the fields that the writer received, without the generated event ID.
     *
     * @param class-string $recorder
     * @param class-string $command
     * @param class-string $writer
     * @param array<string, mixed> $arguments
     * @return array<mixed>
     */
    private function store(string $recorder, string $command, string $writer, string $method, array $arguments, DateTimeImmutable $time): array
    {
        $stored = [];
        $spy = $this->createMock($writer);
        $spy->expects($this->once())->method('write')->willReturnCallback(static function (object $record) use (&$stored): void {
            $stored = get_object_vars($record);
        });

        $this->call(new $recorder($spy, new FixedClock($time)), $command, $method, $arguments);

        $this->assertIsString($stored['eventId']);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $stored['eventId']);
        unset($stored['eventId']);

        return $stored;
    }

    /**
     * @param class-string $command
     * @param array<string, mixed> $arguments
     */
    private function call(object $recorder, string $command, string $method, array $arguments): void
    {
        $record = [$recorder, $method];
        $this->assertIsCallable($record);
        $method === 'record' ? $record(...$arguments) : $record(new $command(...$arguments));
    }
}
