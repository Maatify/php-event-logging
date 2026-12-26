<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\Recorder;

use DateTimeImmutable;
use JsonException;
use JsonSerializable;
use Maatify\EventLogging\AuditTrail\Repository\AuditTrailWriterInterface;
use Maatify\EventLogging\AuditTrail\Criteria\AuditTrailQueryDTO;
use Maatify\EventLogging\AuditTrail\DTO\AuditTrailRecordDTO;
use Maatify\EventLogging\AuditTrail\Service\AuditTrailRecorder;
use Maatify\EventLogging\AuthoritativeAudit\Repository\AuthoritativeAuditOutboxWriterInterface;
use Maatify\EventLogging\AuthoritativeAudit\DTO\AuthoritativeAuditOutboxWriteDTO;
use Maatify\EventLogging\AuthoritativeAudit\Criteria\AuthoritativeAuditQueryDTO;
use Maatify\EventLogging\AuthoritativeAudit\Exception\AuthoritativeAuditInvalidArgumentException;
use Maatify\EventLogging\AuthoritativeAudit\Service\AuthoritativeAuditRecorder;
use Maatify\EventLogging\BehaviorTrace\Repository\BehaviorTraceWriterInterface;
use Maatify\EventLogging\BehaviorTrace\Criteria\BehaviorTraceQueryDTO;
use Maatify\EventLogging\BehaviorTrace\DTO\BehaviorTraceRecordDTO;
use Maatify\EventLogging\BehaviorTrace\Enum\BehaviorTraceActorTypeInterface;
use Maatify\EventLogging\BehaviorTrace\Service\BehaviorTraceRecorder;
use Maatify\EventLogging\BehaviorTrace\Service\BehaviorTraceDefaultPolicy;
use Maatify\EventLogging\DeliveryOperations\Repository\DeliveryOperationsWriterInterface;
use Maatify\EventLogging\DeliveryOperations\DTO\DeliveryOperationRecordDTO;
use Maatify\EventLogging\DeliveryOperations\Criteria\DeliveryOperationsQueryDTO;
use Maatify\EventLogging\DeliveryOperations\Service\DeliveryOperationsRecorder;
use Maatify\EventLogging\DiagnosticsTelemetry\Repository\DiagnosticsTelemetryWriterInterface;
use Maatify\EventLogging\DiagnosticsTelemetry\DTO\DiagnosticsTelemetryRecordDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\Criteria\DiagnosticsTelemetryQueryDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\Enum\DiagnosticsTelemetryActorTypeInterface;
use Maatify\EventLogging\DiagnosticsTelemetry\Enum\DiagnosticsTelemetrySeverityInterface;
use Maatify\EventLogging\DiagnosticsTelemetry\Service\DiagnosticsTelemetryRecorder;
use Maatify\EventLogging\DiagnosticsTelemetry\Service\DiagnosticsTelemetryDefaultPolicy;
use Maatify\EventLogging\Exception\EventLoggingExceptionInterface;
use Maatify\EventLogging\SecuritySignals\Repository\SecuritySignalsWriterInterface;
use Maatify\EventLogging\SecuritySignals\DTO\SecuritySignalRecordDTO;
use Maatify\EventLogging\SecuritySignals\Criteria\SecuritySignalsQueryDTO;
use Maatify\EventLogging\SecuritySignals\Service\SecuritySignalsRecorder;
use Maatify\EventLogging\Tests\Support\CyclicArrays;
use Maatify\EventLogging\Tests\Support\FixedClock;
use Maatify\EventLogging\Tests\Support\SpyLogger;
use Maatify\EventLogging\Tests\Support\ThrowingLogger;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversNothing]
final class RecorderInputHandlingTest extends TestCase
{
    public function testAFailingFallbackLoggerDoesNotDropTheEvent(): void
    {
        $tooLarge = ['note' => str_repeat('x', 70000)];
        $clock = new FixedClock();
        $logger = new ThrowingLogger();

        $audit = $this->createMock(AuditTrailWriterInterface::class);
        $audit->expects($this->once())->method('write');
        (new AuditTrailRecorder($audit, $clock, $logger))->record('view', 'USER', 1, 'doc', 1, metadata: $tooLarge);

        $signals = $this->createMock(SecuritySignalsWriterInterface::class);
        $signals->expects($this->once())->method('write');
        (new SecuritySignalsRecorder($signals, $clock, $logger))->record('login', 'INFO', 'USER', 1, metadata: $tooLarge);

        $behavior = $this->createMock(BehaviorTraceWriterInterface::class);
        $behavior->expects($this->once())->method('write');
        (new BehaviorTraceRecorder($behavior, $clock, $logger))->record('update', 'USER', metadata: $tooLarge);

        $telemetry = $this->createMock(DiagnosticsTelemetryWriterInterface::class);
        $telemetry->expects($this->once())->method('write');
        (new DiagnosticsTelemetryRecorder($telemetry, $clock, $logger))->record('boot', 'INFO', 'USER', metadata: $tooLarge);

        $delivery = $this->createMock(DeliveryOperationsWriterInterface::class);
        $delivery->expects($this->once())->method('write');
        (new DeliveryOperationsRecorder($delivery, $clock, $logger))->record('email', 'send', 'sent', metadata: $tooLarge);
    }

    public function testMetadataThatThrowsWhileItIsEncodedDoesNotDropTheEvent(): void
    {
        $metadata = ['value' => new class implements JsonSerializable {
            public function jsonSerialize(): never
            {
                throw new RuntimeException('Not serializable');
            }
        }];
        $clock = new FixedClock();
        $logger = new SpyLogger();
        $stored = [];
        $store = static function (AuditTrailRecordDTO|SecuritySignalRecordDTO|BehaviorTraceRecordDTO|DiagnosticsTelemetryRecordDTO|DeliveryOperationRecordDTO $record) use (&$stored): void {
            $stored[] = $record->metadata;
        };

        $audit = $this->createMock(AuditTrailWriterInterface::class);
        $audit->expects($this->once())->method('write')->willReturnCallback($store);
        (new AuditTrailRecorder($audit, $clock, $logger))->record('view', 'USER', 1, 'doc', 1, metadata: $metadata);

        $signals = $this->createMock(SecuritySignalsWriterInterface::class);
        $signals->expects($this->once())->method('write')->willReturnCallback($store);
        (new SecuritySignalsRecorder($signals, $clock, $logger))->record('login', 'INFO', 'USER', 1, metadata: $metadata);

        $behavior = $this->createMock(BehaviorTraceWriterInterface::class);
        $behavior->expects($this->once())->method('write')->willReturnCallback($store);
        (new BehaviorTraceRecorder($behavior, $clock, $logger))->record('update', 'USER', metadata: $metadata);

        $telemetry = $this->createMock(DiagnosticsTelemetryWriterInterface::class);
        $telemetry->expects($this->once())->method('write')->willReturnCallback($store);
        (new DiagnosticsTelemetryRecorder($telemetry, $clock, $logger))->record('boot', 'INFO', 'USER', metadata: $metadata);

        $delivery = $this->createMock(DeliveryOperationsWriterInterface::class);
        $delivery->expects($this->once())->method('write')->willReturnCallback($store);
        (new DeliveryOperationsRecorder($delivery, $clock, $logger))->record('email', 'send', 'sent', metadata: $metadata);

        $this->assertSame([
            '{"error":"Metadata dropped due to encoding error"}',
            '{"error":"Metadata dropped due to encoding error"}',
            '{"error":"Metadata dropped due to encoding error"}',
            '{"error":"Metadata dropped due to encoding error"}',
            '{"error":"Metadata dropped: encoding error"}',
        ], $stored);
        $this->assertSame([
            ['level' => 'warning', 'message' => 'AuditTrail metadata JSON encoding failed.', 'context' => ['event_key' => 'view', 'exception_class' => JsonException::class, 'exception_code' => 0]],
            ['level' => 'warning', 'message' => 'SecuritySignals metadata JSON encoding failed.', 'context' => ['signal_type' => 'login', 'exception_class' => JsonException::class, 'exception_code' => 0]],
            ['level' => 'warning', 'message' => 'Behavior trace metadata JSON encoding failed.', 'context' => ['action' => 'update', 'exception_class' => JsonException::class, 'exception_code' => 0]],
            ['level' => 'warning', 'message' => 'Telemetry metadata JSON encoding failed.', 'context' => ['event_key' => 'boot', 'exception_class' => JsonException::class, 'exception_code' => 0]],
            ['level' => 'warning', 'message' => 'DeliveryOperations metadata encoding failed', 'context' => ['exception_class' => JsonException::class, 'exception_code' => 0]],
        ], $logger->logs);
    }

    public function testAFailingBehaviorTraceActorTypeIsReportedWithoutWriting(): void
    {
        $policy = new class extends BehaviorTraceDefaultPolicy {
            public function normalizeActorType(string|BehaviorTraceActorTypeInterface $actorType): BehaviorTraceActorTypeInterface
            {
                return new class implements BehaviorTraceActorTypeInterface {
                    public function value(): string
                    {
                        throw new RuntimeException('No actor type');
                    }
                };
            }
        };
        $logger = new SpyLogger();
        $writer = $this->createMock(BehaviorTraceWriterInterface::class);
        $writer->expects($this->never())->method('write');

        (new BehaviorTraceRecorder($writer, new FixedClock(), $logger, $policy))->record('update', 'USER');

        $this->assertSame([[
            'level' => 'error',
            'message' => 'Behavior trace logging failed',
            'context' => ['action' => 'update', 'exception_class' => RuntimeException::class, 'exception_code' => 0],
        ]], $logger->logs);
    }

    #[DataProvider('failingDiagnosticsValues')]
    public function testAFailingDiagnosticsTelemetryValueIsReportedWithoutWriting(bool $severityFails, int $code): void
    {
        $policy = new class ($severityFails) extends DiagnosticsTelemetryDefaultPolicy {
            public function __construct(private readonly bool $severityFails) {}

            public function normalizeActorType(string|DiagnosticsTelemetryActorTypeInterface $actorType): DiagnosticsTelemetryActorTypeInterface
            {
                return $this->severityFails ? parent::normalizeActorType($actorType) : new class implements DiagnosticsTelemetryActorTypeInterface {
                    public function value(): string
                    {
                        throw new RuntimeException('No actor type', 1);
                    }
                };
            }

            public function normalizeSeverity(string|DiagnosticsTelemetrySeverityInterface $severity): DiagnosticsTelemetrySeverityInterface
            {
                return !$this->severityFails ? parent::normalizeSeverity($severity) : new class implements DiagnosticsTelemetrySeverityInterface {
                    public function value(): string
                    {
                        throw new RuntimeException('No severity', 2);
                    }
                };
            }
        };
        $logger = new SpyLogger();
        $writer = $this->createMock(DiagnosticsTelemetryWriterInterface::class);
        $writer->expects($this->never())->method('write');

        (new DiagnosticsTelemetryRecorder($writer, new FixedClock(), $logger, $policy))->record('boot', 'INFO', 'USER');

        $this->assertSame([[
            'level' => 'error',
            'message' => 'Telemetry logging failed',
            'context' => ['event_key' => 'boot', 'exception_class' => RuntimeException::class, 'exception_code' => $code],
        ]], $logger->logs);
    }

    /** @return iterable<string, array{bool, int}> */
    public static function failingDiagnosticsValues(): iterable
    {
        yield 'actor type' => [false, 1];
        yield 'severity' => [true, 2];
    }

    public function testABlankSignalSeverityIsReportedAndStillRecorded(): void
    {
        $logger = new SpyLogger();
        $writer = $this->createMock(SecuritySignalsWriterInterface::class);
        $writer->expects($this->once())->method('write')
            ->with($this->callback(static fn(SecuritySignalRecordDTO $record): bool => $record->severity === 'INFO'));

        (new SecuritySignalsRecorder($writer, new FixedClock(), $logger))->record('login', ' ', 'USER', 1);

        $this->assertSame([[
            'level' => 'warning',
            'message' => 'SecuritySignals severity is not supported. Recording the policy fallback.',
            'context' => ['signal_type' => 'login', 'severity' => ' ', 'recorded_severity' => 'INFO'],
        ]], $logger->logs);
    }

    public function testAnUnlistedSignalSeverityAndActorTypeAreRecordedAsGiven(): void
    {
        $logger = new SpyLogger();
        $writer = $this->createMock(SecuritySignalsWriterInterface::class);
        $writer->expects($this->once())->method('write')->with($this->callback(
            static fn(SecuritySignalRecordDTO $record): bool => $record->severity === 'HIGH' && $record->actorType === 'CUSTOMER',
        ));

        (new SecuritySignalsRecorder($writer, new FixedClock(), $logger))->record('login', 'high', 'customer', 1);

        $this->assertSame([], $logger->logs);
    }

    public function testASupportedSignalSeverityInAnyLetterCaseIsNotReported(): void
    {
        $logger = new SpyLogger();
        $writer = $this->createMock(SecuritySignalsWriterInterface::class);
        $writer->expects($this->once())->method('write')
            ->with($this->callback(static fn(SecuritySignalRecordDTO $record): bool => $record->severity === 'WARNING'));

        (new SecuritySignalsRecorder($writer, new FixedClock(), $logger))->record('login', 'warning', 'USER', 1);

        $this->assertSame([], $logger->logs);
    }

    public function testAnEmptyDeliveryActorTypeIsRecordedAsNull(): void
    {
        $writer = $this->createMock(DeliveryOperationsWriterInterface::class);
        $writer->expects($this->once())->method('write')
            ->with($this->callback(static fn(DeliveryOperationRecordDTO $record): bool => $record->actorType === null));

        (new DeliveryOperationsRecorder($writer, new FixedClock()))->record('email', 'send', 'sent', actorType: '');
    }

    #[DataProvider('durationsInRange')]
    public function testDurationInRangeIsKept(int $duration): void
    {
        $logger = new SpyLogger();
        $writer = $this->createMock(DiagnosticsTelemetryWriterInterface::class);
        $writer->expects($this->once())->method('write')
            ->with($this->callback(static fn(DiagnosticsTelemetryRecordDTO $event): bool => $event->durationMs === $duration));

        (new DiagnosticsTelemetryRecorder($writer, new FixedClock(), $logger))->record('boot', 'INFO', 'USER', durationMs: $duration);

        $this->assertSame([], $logger->logs);
    }

    /** @return iterable<string, array{int}> */
    public static function durationsInRange(): iterable
    {
        yield 'zero' => [0];
        yield 'highest of its column' => [4_294_967_295];
    }

    #[DataProvider('durationsOutOfRange')]
    public function testDurationOutOfRangeIsRecordedAsUnknown(int $duration): void
    {
        $logger = new SpyLogger();
        $writer = $this->createMock(DiagnosticsTelemetryWriterInterface::class);
        $writer->expects($this->once())->method('write')
            ->with($this->callback(static fn(DiagnosticsTelemetryRecordDTO $event): bool => $event->durationMs === null));

        (new DiagnosticsTelemetryRecorder($writer, new FixedClock(), $logger))->record(str_repeat('ع', 256), 'INFO', 'USER', durationMs: $duration);

        $this->assertSame([[
            'level' => 'warning',
            'message' => 'Telemetry duration is out of range. Recording it as unknown.',
            'context' => ['event_key' => str_repeat('ع', 255), 'duration_ms' => $duration],
        ]], $logger->logs);
    }

    /** @return iterable<string, array{int}> */
    public static function durationsOutOfRange(): iterable
    {
        yield 'negative' => [-1];
        yield 'above its column' => [4_294_967_296];
    }

    public function testZeroTextIsNotLost(): void
    {
        $writer = $this->createMock(SecuritySignalsWriterInterface::class);
        $writer->expects($this->once())->method('write')
            ->with($this->callback(static fn(SecuritySignalRecordDTO $record): bool => $record->requestId === '0'));

        (new SecuritySignalsRecorder($writer, new FixedClock()))->record('login', 'INFO', 'USER', 1, requestId: '0');
    }

    public function testInvalidUtf8AndLongTextFitTheirColumns(): void
    {
        $audit = $this->createMock(AuditTrailWriterInterface::class);
        $audit->expects($this->once())->method('write')->with($this->callback(
            static fn(AuditTrailRecordDTO $record): bool => $record->entityType === 'a?b'
                && $record->eventKey === str_repeat('ع', 255),
        ));
        (new AuditTrailRecorder($audit, new FixedClock()))->record(str_repeat('ع', 300), 'USER', 1, "a\xFFb", 1);

        $delivery = $this->createMock(DeliveryOperationsWriterInterface::class);
        $delivery->expects($this->once())->method('write')->with($this->callback(
            static fn(DeliveryOperationRecordDTO $record): bool => strlen((string) $record->errorMessage) <= 65535
                && mb_strlen((string) $record->actorType) === 32,
        ));
        (new DeliveryOperationsRecorder($delivery, new FixedClock()))->record(
            'email',
            'send',
            'failed',
            actorType: str_repeat('A', 40),
            errorMessage: str_repeat('😀', 70000),
        );
    }

    #[DataProvider('invalidAuthoritativeValues')]
    public function testAuthoritativeAuditRejectsUnusableValues(string $riskLevel, string $actorType): void
    {
        $writer = $this->createMock(AuthoritativeAuditOutboxWriterInterface::class);
        $writer->expects($this->never())->method('write');

        $this->expectException(AuthoritativeAuditInvalidArgumentException::class);
        (new AuthoritativeAuditRecorder($writer, new FixedClock()))->record('update', $riskLevel, $actorType, 1, 'doc', 1, [], 'corr');
    }

    /** @return iterable<string, array{string, string}> */
    public static function invalidAuthoritativeValues(): iterable
    {
        yield 'empty risk level' => ['', 'USER'];
        yield 'unknown risk level' => ['SEVERE', 'USER'];
        yield 'risk level with spaces' => [' LOW ', 'USER'];
        yield 'empty actor type' => ['LOW', ' '];
        yield 'actor type longer than its column' => ['LOW', str_repeat('A', 33)];
    }

    public function testAuthoritativeAuditNormalizesAcceptedValues(): void
    {
        $writer = $this->createMock(AuthoritativeAuditOutboxWriterInterface::class);
        $writer->expects($this->once())->method('write')->with($this->callback(
            static fn(AuthoritativeAuditOutboxWriteDTO $record): bool => $record->riskLevel === 'HIGH' && $record->actorType === 'HOST_ROLE',
        ));

        (new AuthoritativeAuditRecorder($writer, new FixedClock()))->record('update', 'high', 'host_role', 1, 'doc', 1, [], 'corr');
    }

    public function testAuthoritativeAuditKeepsSpacesInTheActorType(): void
    {
        $writer = $this->createMock(AuthoritativeAuditOutboxWriterInterface::class);
        $writer->expects($this->once())->method('write')->with($this->callback(
            static fn(AuthoritativeAuditOutboxWriteDTO $record): bool => $record->actorType === ' ADMIN ',
        ));

        (new AuthoritativeAuditRecorder($writer, new FixedClock()))->record('update', 'LOW', ' admin ', 1, 'doc', 1, [], 'corr');
    }

    public function testMetadataThatIsTooLargeIsDroppedWithoutBuildingItAgain(): void
    {
        $rows = array_fill(0, 300_000, ['abc' => 1]);
        $metadata = ['rows' => new class ($rows) implements JsonSerializable {
            /** @param list<array<string, int>> $rows */
            public function __construct(private readonly array $rows) {}

            /** @return list<array<string, int>> */
            public function jsonSerialize(): array
            {
                return $this->rows;
            }
        }];
        $writer = $this->createMock(BehaviorTraceWriterInterface::class);
        $writer->expects($this->once())->method('write');

        memory_reset_peak_usage();
        $before = memory_get_usage();
        (new BehaviorTraceRecorder($writer, new FixedClock()))->record('update', 'USER', metadata: $metadata);

        $this->assertLessThan(20_000_000, memory_get_peak_usage() - $before);
    }

    public function testAuthoritativeAuditRejectsAPayloadThatContainsItself(): void
    {
        $writer = $this->createMock(AuthoritativeAuditOutboxWriterInterface::class);
        $writer->expects($this->never())->method('write');

        $this->expectException(AuthoritativeAuditInvalidArgumentException::class);
        (new AuthoritativeAuditRecorder($writer, new FixedClock()))->record('update', 'LOW', 'USER', 1, 'doc', 1, CyclicArrays::tree(), 'corr');
    }

    /** @param class-string $queryClass */
    #[DataProvider('queryClasses')]
    public function testHalfACursorIsRejected(string $queryClass): void
    {
        foreach ([['cursorOccurredAt' => new DateTimeImmutable('2024-01-01')], ['cursorId' => 1]] as $arguments) {
            try {
                new $queryClass(...$arguments);
                $this->fail('Expected the incomplete cursor to be rejected.');
            } catch (EventLoggingExceptionInterface $exception) {
                $this->assertStringContainsString('cursorOccurredAt and cursorId', $exception->getMessage());
            }
        }
    }

    /** @return iterable<string, array{class-string}> */
    public static function queryClasses(): iterable
    {
        yield 'AuditTrail' => [AuditTrailQueryDTO::class];
        yield 'AuthoritativeAudit' => [AuthoritativeAuditQueryDTO::class];
        yield 'BehaviorTrace' => [BehaviorTraceQueryDTO::class];
        yield 'DeliveryOperations' => [DeliveryOperationsQueryDTO::class];
        yield 'DiagnosticsTelemetry' => [DiagnosticsTelemetryQueryDTO::class];
        yield 'SecuritySignals' => [SecuritySignalsQueryDTO::class];
    }
}
