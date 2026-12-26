<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\Recorder;

use DateTimeImmutable;
use Error;
use JsonException;
use JsonSerializable;
use Maatify\EventLogging\AuditTrail\Command\RecordAuditTrailCommand;
use Maatify\EventLogging\AuditTrail\DTO\AuditTrailRecordDTO;
use Maatify\EventLogging\AuditTrail\Exception\AuditTrailInvalidArgumentException;
use Maatify\EventLogging\AuditTrail\Repository\AuditTrailWriterInterface;
use Maatify\EventLogging\AuditTrail\Service\AuditTrailPolicyInterface;
use Maatify\EventLogging\AuditTrail\Service\AuditTrailRecorder;
use Maatify\EventLogging\AuthoritativeAudit\Exception\AuthoritativeAuditInvalidArgumentException;
use Maatify\EventLogging\AuthoritativeAudit\Exception\AuthoritativeAuditStorageException;
use Maatify\EventLogging\AuthoritativeAudit\Repository\AuthoritativeAuditOutboxWriterInterface;
use Maatify\EventLogging\AuthoritativeAudit\Service\AuthoritativeAuditRecorder;
use Maatify\EventLogging\DiagnosticsTelemetry\Repository\DiagnosticsTelemetryWriterInterface;
use Maatify\EventLogging\DiagnosticsTelemetry\Service\DiagnosticsTelemetryRecorder;
use Maatify\EventLogging\Factory\EventLoggingProviderFactory;
use Maatify\EventLogging\SecuritySignals\DTO\SecuritySignalRecordDTO;
use Maatify\EventLogging\SecuritySignals\Repository\SecuritySignalsWriterInterface;
use Maatify\EventLogging\SecuritySignals\Service\SecuritySignalsPolicyInterface;
use Maatify\EventLogging\SecuritySignals\Service\SecuritySignalsRecorder;
use Maatify\EventLogging\Tests\Support\CountingFailingPdo;
use Maatify\EventLogging\Tests\Support\FixedClock;
use Maatify\EventLogging\Tests\Support\RecordedEvents;
use Maatify\EventLogging\Tests\Support\SpyLogger;
use Maatify\EventLogging\Tests\Support\ThrowingLogger;
use Maatify\SharedCommon\Contracts\ClockInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * What each recorder hands to its writer, and what it reports, through both of its methods.
 *
 * @phpstan-import-type Event from RecordedEvents
 */
#[CoversNothing]
final class RecorderFieldsTest extends TestCase
{
    private const array METHODS = ['record', 'recordCommand'];

    /** Message of a lost event, of metadata that is too large, and of metadata that cannot be encoded. */
    private const array MESSAGES = [
        'AuditTrail' => ['AuditTrail logging failed', 'AuditTrail metadata exceeded limit. Dropping metadata.', 'AuditTrail metadata JSON encoding failed.'],
        'SecuritySignals' => ['SecuritySignals logging failed', 'SecuritySignals metadata exceeded limit. Dropping metadata.', 'SecuritySignals metadata JSON encoding failed.'],
        'BehaviorTrace' => ['Behavior trace logging failed', 'Behavior trace metadata exceeded limit. Dropping metadata.', 'Behavior trace metadata JSON encoding failed.'],
        'DiagnosticsTelemetry' => ['Telemetry logging failed', 'Telemetry metadata exceeded limit. Dropping metadata.', 'Telemetry metadata JSON encoding failed.'],
        'DeliveryOperations' => ['DeliveryOperations logging failed', 'DeliveryOperations metadata too large', 'DeliveryOperations metadata encoding failed'],
    ];

    /** Context key and field that name the event in a report. DeliveryOperations names none. */
    private const array NAMES = [
        'AuditTrail' => ['event_key', 'eventKey'],
        'SecuritySignals' => ['signal_type', 'signalType'],
        'BehaviorTrace' => ['action', 'action'],
        'DiagnosticsTelemetry' => ['event_key', 'eventKey'],
    ];

    /** @param Event $event */
    #[DataProvider('allDomains')]
    public function testEveryFieldReachesTheWriterAndFitsItsColumn(string $domain, array $event): void
    {
        $time = new DateTimeImmutable('2030-05-06T07:08:09.000010+00:00');
        $ids = [];

        foreach (RecordedEvents::variants($event) as $variant => ['given' => $given, 'stored' => $expected]) {
            $expected[$domain === 'AuthoritativeAudit' ? 'createdAt' : 'occurredAt'] = $time;
            ksort($expected);
            foreach (self::METHODS as $method) {
                $stored = [];
                $writer = $this->createMock($event['writer']);
                $writer->expects($this->once())->method('write')->willReturnCallback(static function (object $record) use (&$stored): void {
                    $stored = get_object_vars($record);
                });

                $this->call($event, $writer, new FixedClock($time), null, $method, $given);

                $this->assertIsString($stored['eventId']);
                $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $stored['eventId']);
                $ids[] = $stored['eventId'];
                unset($stored['eventId']);
                ksort($stored);
                $this->assertSame($expected, $stored, "$variant, $method");
            }
        }
        $this->assertCount(6, array_unique($ids));
    }

    /** @param Event $event */
    #[DataProvider('failOpenDomains')]
    public function testAFailedWriteIsReportedOnceAndNeitherThrownNorRetried(string $domain, array $event): void
    {
        foreach ($this->failures() as $failure) {
            foreach (self::METHODS as $method) {
                foreach ([new SpyLogger(), new ThrowingLogger($failure), null] as $logger) {
                    $writer = $this->createMock($event['writer']);
                    $writer->expects($this->once())->method('write')->willThrowException($failure);

                    $this->call($event, $writer, new FixedClock(), $logger, $method, RecordedEvents::variants($event)['every field']['given']);

                    if ($logger instanceof SpyLogger) {
                        $this->assertReport('error', self::MESSAGES[$domain][0], [...$this->described($failure), ...$this->eventName($domain, $event)], $logger);
                    }
                }
            }
        }
    }

    /** @param Event $event */
    #[DataProvider('failOpenDomains')]
    public function testAFailingClockIsReportedAndNotThrown(string $domain, array $event): void
    {
        foreach ($this->failures() as $failure) {
            $clock = $this->createStub(ClockInterface::class);
            $clock->method('now')->willThrowException($failure);
            foreach (self::METHODS as $method) {
                foreach ([new SpyLogger(), new ThrowingLogger($failure), null] as $logger) {
                    $writer = $this->createMock($event['writer']);
                    $writer->expects($this->never())->method('write');

                    $this->call($event, $writer, $clock, $logger, $method, RecordedEvents::variants($event)['every field']['given']);

                    if ($logger instanceof SpyLogger) {
                        $name = $domain === 'SecuritySignals' ? $this->eventName($domain, $event) : $this->identifiers($event);
                        $this->assertReport('error', self::MESSAGES[$domain][0], [...$this->described($failure), ...$name], $logger);
                    }
                }
            }
        }
    }

    /** @param Event $event */
    #[DataProvider('failOpenDomains')]
    public function testMetadataThatIsDroppedIsReported(string $domain, array $event): void
    {
        $given = RecordedEvents::variants($event)['every field']['given'];
        $name = $this->eventName($domain, $event);

        $logger = new SpyLogger();
        $this->call($event, $this->createStub($event['writer']), new FixedClock(), $logger, 'record', [...$given, 'metadata' => ['n' => str_repeat('x', 70_000)]]);
        $this->assertReport('warning', self::MESSAGES[$domain][1], ['size' => 70_008, ...$name], $logger);

        foreach ($this->failures() as $failure) {
            $value = $this->createStub(JsonSerializable::class);
            $value->method('jsonSerialize')->willThrowException($failure);
            $logger = new SpyLogger();
            $this->call($event, $this->createStub($event['writer']), new FixedClock(), $logger, 'record', [...$given, 'metadata' => ['value' => $value]]);
            $this->assertReport('warning', self::MESSAGES[$domain][2], [...$this->described(new JsonException()), ...$name], $logger);

            // Only the metadata is dropped, also when the logger fails.
            foreach ([['n' => str_repeat('x', 70_000)], ['value' => $value]] as $metadata) {
                $writer = $this->createMock($event['writer']);
                $writer->expects($this->once())->method('write');
                $this->call($event, $writer, new FixedClock(), new ThrowingLogger($failure), 'record', [...$given, 'metadata' => $metadata]);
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
            ['signal_type' => str_repeat('ع', 100), 'exception_class' => RuntimeException::class, 'exception_code' => 0],
        ], array_column($logger->logs, 'context'));
    }

    public function testAuthoritativeAuditDoesNotRetryAFailedWrite(): void
    {
        $writer = $this->createMock(AuthoritativeAuditOutboxWriterInterface::class);
        $writer->expects($this->once())->method('write')->willThrowException(new RuntimeException('Disk full'));

        $this->expectExceptionMessage('Disk full');
        (new AuthoritativeAuditRecorder($writer, new FixedClock()))->record('update', 'doc', 1, 'LOW', str_repeat('A', 32), 1, [], 'corr');
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function testAFailedStatementIsExecutedOnlyOnce(bool $throws): void
    {
        $pdo = new CountingFailingPdo($throws);
        $provider = EventLoggingProviderFactory::createDefault($pdo, new FixedClock());

        $provider->auditTrail()->record('view', 'USER', 1, 'doc', 1);
        $provider->securitySignals()->record('login', 'INFO', 'USER', 1);
        $provider->behaviorTrace()->record('update', 'USER');
        $provider->diagnosticsTelemetry()->record('boot', 'INFO', 'USER');
        $provider->deliveryOperations()->record('email', 'send', 'sent');
        $this->assertSame(5, $pdo->executions);

        $caught = null;
        try {
            $provider->authoritativeAudit()->record('update', 'doc', 1, 'LOW', 'USER', 1, [], 'corr');
        } catch (AuthoritativeAuditStorageException $exception) {
            $caught = $exception;
        }
        $this->assertNotNull($caught);
        $this->assertSame(6, $pdo->executions);
    }

    /** @return iterable<string, array{string, Event}> */
    public static function allDomains(): iterable
    {
        foreach (RecordedEvents::all() as $domain => $event) {
            yield $domain => [$domain, $event];
        }
    }

    /** @return iterable<string, array{string, Event}> */
    public static function failOpenDomains(): iterable
    {
        foreach (RecordedEvents::failOpen() as $domain => $event) {
            yield $domain => [$domain, $event];
        }
    }

    /** @return list<Throwable> */
    private function failures(): array
    {
        return [new RuntimeException('No luck'), new Error('No luck', 3)];
    }

    /** @return array<string, int|string> */
    private function described(Throwable $failure): array
    {
        return ['exception_class' => $failure::class, 'exception_code' => (int) $failure->getCode()];
    }

    /**
     * The event name and identifiers as a report must show them: cut and repaired like the stored values.
     *
     * @param Event $event
     * @return array<string, mixed>
     */
    private function eventName(string $domain, array $event): array
    {
        if (!isset(self::NAMES[$domain])) {
            return $this->identifiers($event);
        }
        [$key, $field] = self::NAMES[$domain];

        return [$key => $event['fields'][$field][1], ...$this->identifiers($event)];
    }

    /**
     * The identifiers that every report carries, as they are stored.
     *
     * @param Event $event
     * @return array<string, mixed>
     */
    private function identifiers(array $event): array
    {
        return ['request_id' => $event['fields']['requestId'][1], 'correlation_id' => $event['fields']['correlationId'][1]];
    }

    /** @param array<string, mixed> $context */
    private function assertReport(string $level, string $message, array $context, SpyLogger $logger): void
    {
        $this->assertCount(1, $logger->logs);
        $log = $logger->logs[0];
        ksort($context);
        ksort($log['context']);
        $this->assertSame(['level' => $level, 'message' => $message, 'context' => $context], $log);
    }

    /**
     * @param Event $event
     * @param array<string, mixed> $arguments
     */
    private function call(array $event, object $writer, ClockInterface $clock, ?LoggerInterface $logger, string $method, array $arguments): void
    {
        $recorder = $logger === null ? new $event['recorder']($writer, $clock) : new $event['recorder']($writer, $clock, $logger);
        $record = [$recorder, $method];
        $this->assertIsCallable($record);
        $method === 'record' ? $record(...$arguments) : $record(new $event['command'](...$arguments));
    }

    /** @param Event $event */
    #[DataProvider('failOpenDomains')]
    public function testOneTimeCodesAndSessionSecretsNeverReachTheWriter(string $domain, array $event): void
    {
        $given = RecordedEvents::variants($event)['every field']['given'];
        $given['metadata'] = ['otp' => '123456', 'login' => ['sessionId' => 'abc', 'sessions_ended' => 3]];
        foreach (self::METHODS as $method) {
            $stored = [];
            $writer = $this->createMock($event['writer']);
            $writer->expects($this->once())->method('write')->willReturnCallback(static function (object $record) use (&$stored): void {
                $stored = get_object_vars($record);
            });
            $this->call($event, $writer, new FixedClock(), null, $method, $given);

            $this->assertSame('{"otp":"[redacted]","login":{"sessionId":"[redacted]","sessions_ended":3}}', $stored['metadata'] ?? null, $domain);
        }
    }

    public function testAOneTimeCodeInTheReferrerPathNeverReachesTheWriter(): void
    {
        $writer = $this->createMock(AuditTrailWriterInterface::class);
        $writer->expects($this->once())->method('write')
            ->with($this->callback(static fn(AuditTrailRecordDTO $record): bool => $record->referrerPath === '/login/otp/[redacted]'));

        (new AuditTrailRecorder($writer, new FixedClock()))->record('view', 'USER', 1, 'doc', 1, referrerPath: '/login/otp/123456');
    }

    public function testAuthoritativeAuditRejectsOneTimeCodesAndSessionSecrets(): void
    {
        foreach ([['otp' => '123456'], ['login' => ['sessionId' => 'abc']]] as $payload) {
            $writer = $this->createMock(AuthoritativeAuditOutboxWriterInterface::class);
            $writer->expects($this->never())->method('write');
            $caught = null;
            try {
                (new AuthoritativeAuditRecorder($writer, new FixedClock()))->record('update', 'doc', 1, 'LOW', 'USER', 1, $payload, 'corr');
            } catch (AuthoritativeAuditInvalidArgumentException $caught) {
            }
            $this->assertNotNull($caught);
            $this->assertStringNotContainsString('123456', $caught->getMessage());
        }
    }

    /** @param Event $event */
    #[DataProvider('failOpenDomains')]
    public function testAnInvalidEventIsReportedWithItsIdentifiers(string $domain, array $event): void
    {
        $required = self::NAMES[$domain][1] ?? 'channel';
        $given = [...RecordedEvents::variants($event)['every field']['given'], $required => ' '];
        $ids = $this->identifiers($event);

        foreach ([[], ['requestId' => null], ['correlationId' => null], ['requestId' => null, 'correlationId' => null]] as $missing) {
            $expected = $ids;
            if (array_key_exists('requestId', $missing)) {
                unset($expected['request_id']);
            }
            if (array_key_exists('correlationId', $missing)) {
                unset($expected['correlation_id']);
            }
            $logger = new SpyLogger();
            $this->call($event, $this->createStub($event['writer']), new FixedClock(), $logger, 'record', [...$given, ...$missing]);

            $this->assertCount(1, $logger->logs);
            $this->assertSame($expected, array_diff_key($logger->logs[0]['context'], ['reason' => 1, 'exception_class' => 1, 'exception_code' => 1]));
        }

        // Only a missing identifier is left out, not one that PHP treats as false.
        foreach (['0', ''] as $id) {
            $logger = new SpyLogger();
            $this->call($event, $this->createStub($event['writer']), new FixedClock(), $logger, 'record', [...$given, 'requestId' => $id, 'correlationId' => $id]);

            $this->assertCount(1, $logger->logs);
            $this->assertSame(
                ['request_id' => $id, 'correlation_id' => $id],
                array_diff_key($logger->logs[0]['context'], ['reason' => 1, 'exception_class' => 1, 'exception_code' => 1]),
            );
        }
    }

    public function testAReplacedSeverityOrDurationIsReportedWithTheIdentifiers(): void
    {
        $logger = new SpyLogger();
        (new SecuritySignalsRecorder($this->createStub(SecuritySignalsWriterInterface::class), new FixedClock(), $logger))
            ->record('login', '', 'USER', 1, correlationId: 'corr', requestId: 'req');
        (new DiagnosticsTelemetryRecorder($this->createStub(DiagnosticsTelemetryWriterInterface::class), new FixedClock(), $logger))
            ->record('boot', 'INFO', 'USER', correlationId: 'corr', requestId: 'req', durationMs: -1);

        $this->assertSame([
            ['signal_type' => 'login', 'severity' => '', 'recorded_severity' => 'INFO', 'request_id' => 'req', 'correlation_id' => 'corr'],
            ['event_key' => 'boot', 'duration_ms' => -1, 'request_id' => 'req', 'correlation_id' => 'corr'],
        ], array_column($logger->logs, 'context'));
    }

    /**
     * @param Event $event
     * @param array<string, mixed> $invalid
     */
    #[DataProvider('rejectedValues')]
    public function testTheReportOfARejectedEventSaysWhy(array $event, array $invalid, string $reason): void
    {
        $given = [...RecordedEvents::variants($event)['every field']['given'], ...$invalid];
        $logger = new SpyLogger();
        $writer = $this->createMock($event['writer']);
        $writer->expects($this->never())->method('write');

        $this->call($event, $writer, new FixedClock(), $logger, 'record', $given);

        $this->assertCount(1, $logger->logs);
        $this->assertSame('error', $logger->logs[0]['level']);
        $this->assertSame($reason, $logger->logs[0]['context']['reason'] ?? null);
    }

    /** @return iterable<string, array{Event, array<string, mixed>, string}> */
    public static function rejectedValues(): iterable
    {
        $events = [];
        foreach (self::failOpenDomains() as [$domain, $event]) {
            $events[$domain] = $event;
        }

        yield 'AuditTrail text' => [$events['AuditTrail'], ['eventKey' => ' '], 'Audit trail event key must not be empty.'];
        yield 'AuditTrail ID' => [$events['AuditTrail'], ['entityId' => 0], 'Audit trail entityId must be a positive integer or 1 to 64 visible ASCII characters when provided.'];
        yield 'SecuritySignals' => [$events['SecuritySignals'], ['signalType' => ''], 'Security signal type must not be empty.'];
        yield 'BehaviorTrace' => [$events['BehaviorTrace'], ['actorId' => -1], 'Behavior trace actorId must be a positive integer or 1 to 64 visible ASCII characters when provided.'];
        yield 'DiagnosticsTelemetry' => [$events['DiagnosticsTelemetry'], ['eventKey' => ''], 'Diagnostics telemetry event key must not be empty.'];
        yield 'DeliveryOperations' => [$events['DeliveryOperations'], ['attemptNo' => -1], 'Delivery operation attempt number must be zero or greater.'];
    }

    /** Host code can put event values in the message of any exception, even one of the package. */
    public function testAnExceptionFromHostCodeNeverGivesAReason(): void
    {
        $failure = new AuditTrailInvalidArgumentException('secret value');
        $policy = $this->createStub(AuditTrailPolicyInterface::class);
        $policy->method('normalizeActorType')->willThrowException($failure);
        $writer = $this->createStub(AuditTrailWriterInterface::class);
        $logger = new SpyLogger();
        $replaced = new class ($writer, new FixedClock(), $logger) extends AuditTrailRecorder {
            public function recordCommand(RecordAuditTrailCommand $command): void
            {
                throw new AuditTrailInvalidArgumentException('secret value');
            }
        };

        (new AuditTrailRecorder($writer, new FixedClock(), $logger, $policy))->record('view', 'USER', 1, 'doc', 1);
        $replaced->record('view', 'USER', 1, 'doc', 1);

        $this->assertCount(2, $logger->logs);
        foreach ($logger->logs as $log) {
            $this->assertSame(['exception_class' => AuditTrailInvalidArgumentException::class, 'exception_code' => 0], $log['context']);
        }
    }
}
