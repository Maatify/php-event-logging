<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\Recorder;

use Closure;
use DateTimeImmutable;
use JsonException;
use JsonSerializable;
use Maatify\EventLogging\AuditTrail\DTO\AuditTrailRecordDTO;
use Maatify\EventLogging\AuditTrail\Exception\AuditTrailStorageException;
use Maatify\EventLogging\AuditTrail\Repository\Mysql\AuditTrailWriterMysqlRepository;
use Maatify\EventLogging\AuthoritativeAudit\DTO\AuthoritativeAuditOutboxWriteDTO;
use Maatify\EventLogging\AuthoritativeAudit\Exception\AuthoritativeAuditStorageException;
use Maatify\EventLogging\AuthoritativeAudit\Repository\Mysql\AuthoritativeAuditOutboxWriterMysqlRepository;
use Maatify\EventLogging\BehaviorTrace\DTO\BehaviorTraceRecordDTO;
use Maatify\EventLogging\BehaviorTrace\Exception\BehaviorTraceStorageException;
use Maatify\EventLogging\BehaviorTrace\Repository\Mysql\BehaviorTraceWriterMysqlRepository;
use Maatify\EventLogging\DeliveryOperations\DTO\DeliveryOperationRecordDTO;
use Maatify\EventLogging\DeliveryOperations\Exception\DeliveryOperationsStorageException;
use Maatify\EventLogging\DeliveryOperations\Repository\Mysql\DeliveryOperationsWriterMysqlRepository;
use Maatify\EventLogging\DiagnosticsTelemetry\DTO\DiagnosticsTelemetryRecordDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\Exception\DiagnosticsTelemetryStorageException;
use Maatify\EventLogging\DiagnosticsTelemetry\Repository\Mysql\DiagnosticsTelemetryWriterMysqlRepository;
use Maatify\EventLogging\Exception\EventLoggingExceptionInterface;
use Maatify\EventLogging\SecuritySignals\DTO\SecuritySignalRecordDTO;
use Maatify\EventLogging\SecuritySignals\Exception\SecuritySignalsStorageException;
use Maatify\EventLogging\SecuritySignals\Repository\Mysql\SecuritySignalsWriterMysqlRepository;
use Maatify\EventLogging\Tests\Support\FakePdo;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class WriterEncodingFailureTest extends TestCase
{
    /**
     * @param Closure(FakePdo, array<string, mixed>): void $write
     * @param class-string<EventLoggingExceptionInterface> $exceptionClass
     */
    #[DataProvider('writers')]
    public function testWrapsWhatAnObjectInTheMetadataThrows(Closure $write, string $exceptionClass): void
    {
        $failure = new RuntimeException('Not serializable');
        $metadata = ['value' => new class ($failure) implements JsonSerializable {
            public function __construct(private readonly RuntimeException $failure) {}

            public function jsonSerialize(): never
            {
                throw $this->failure;
            }
        }];
        $pdo = new FakePdo();

        try {
            $write($pdo, $metadata);
            $this->fail('Expected the storage exception of the domain.');
        } catch (EventLoggingExceptionInterface $exception) {
            $this->assertInstanceOf($exceptionClass, $exception);
            $this->assertStringContainsString('Not serializable', $exception->getMessage());
            $this->assertInstanceOf(JsonException::class, $exception->getPrevious());
            $this->assertSame($failure, $exception->getPrevious()->getPrevious());
        }
        $this->assertNull($pdo->lastStatement);
    }

    /** @return iterable<string, array{Closure(FakePdo, array<string, mixed>): void, class-string<EventLoggingExceptionInterface>}> */
    public static function writers(): iterable
    {
        $time = new DateTimeImmutable('2024-01-01');

        yield 'AuditTrail' => [static function (FakePdo $pdo, array $metadata) use ($time): void {
            /** @var array<string, mixed> $metadata */
            (new AuditTrailWriterMysqlRepository($pdo))->write(new AuditTrailRecordDTO('id', 'USER', 1, 'view', 'doc', 1, null, null, null, null, null, null, null, null, null, null, $metadata, $time));
        }, AuditTrailStorageException::class];
        yield 'SecuritySignals' => [static function (FakePdo $pdo, array $metadata) use ($time): void {
            /** @var array<string, mixed> $metadata */
            (new SecuritySignalsWriterMysqlRepository($pdo))->write(new SecuritySignalRecordDTO('id', 'USER', 1, 'login', 'INFO', null, null, null, null, null, $metadata, $time));
        }, SecuritySignalsStorageException::class];
        yield 'BehaviorTrace' => [static function (FakePdo $pdo, array $metadata) use ($time): void {
            (new BehaviorTraceWriterMysqlRepository($pdo))->write(new BehaviorTraceRecordDTO('id', 'update', null, null, 'USER', 1, null, null, null, null, null, $metadata, $time));
        }, BehaviorTraceStorageException::class];
        yield 'DiagnosticsTelemetry' => [static function (FakePdo $pdo, array $metadata) use ($time): void {
            (new DiagnosticsTelemetryWriterMysqlRepository($pdo))->write(new DiagnosticsTelemetryRecordDTO('id', 'boot', 'INFO', 'USER', 1, null, null, null, null, null, null, $metadata, $time));
        }, DiagnosticsTelemetryStorageException::class];
        yield 'DeliveryOperations' => [static function (FakePdo $pdo, array $metadata) use ($time): void {
            (new DeliveryOperationsWriterMysqlRepository($pdo))->write(new DeliveryOperationRecordDTO('id', 'email', 'send', null, null, null, null, 'sent', 0, null, null, null, null, null, null, null, null, $metadata, $time));
        }, DeliveryOperationsStorageException::class];
        yield 'AuthoritativeAudit' => [static function (FakePdo $pdo, array $payload) use ($time): void {
            (new AuthoritativeAuditOutboxWriterMysqlRepository($pdo))->write(new AuthoritativeAuditOutboxWriteDTO('id', 'USER', 1, 'update', 'doc', 1, 'LOW', $payload, 'corr', $time));
        }, AuthoritativeAuditStorageException::class];
    }
}
