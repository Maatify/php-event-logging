<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\Common\Repository\Mysql;

use Closure;
use DateTimeImmutable;
use JsonException;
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
use Maatify\EventLogging\SecuritySignals\DTO\SecuritySignalRecordDTO;
use Maatify\EventLogging\SecuritySignals\Exception\SecuritySignalsStorageException;
use Maatify\EventLogging\SecuritySignals\Repository\Mysql\SecuritySignalsWriterMysqlRepository;
use Maatify\EventLogging\Tests\Support\FakePdo;
use Maatify\EventLogging\Tests\Support\FakeStatement;
use PDO;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Throwable;

/** A host can call a writer directly, so each one must report data that has no JSON form. */
#[CoversNothing]
final class WriterEncodingContractTest extends TestCase
{
    private const array DATA = ['note' => "\xB1"];

    /**
     * @param Closure(PDO, DateTimeImmutable): void $write
     * @param class-string<Throwable> $storageException
     */
    #[DataProvider('writers')]
    public function testDataWithoutAJsonFormIsAStorageFailure(Closure $write, string $storageException): void
    {
        $pdo = new FakePdo();

        try {
            $write($pdo, new DateTimeImmutable('2024-01-01'));
            $this->fail('Expected the storage exception of the domain.');
        } catch (Throwable $exception) {
            $this->assertInstanceOf($storageException, $exception);
            $this->assertInstanceOf(JsonException::class, $exception->getPrevious());
        }
        foreach ($pdo->statements as $statement) {
            $this->assertInstanceOf(FakeStatement::class, $statement);
            $this->assertSame([[], []], [$statement->executedParams, $statement->boundValues]);
        }
    }

    /** @return iterable<string, array{Closure(PDO, DateTimeImmutable): void, class-string<Throwable>}> */
    public static function writers(): iterable
    {
        yield 'AuthoritativeAudit' => [
            static fn(PDO $pdo, DateTimeImmutable $at) => (new AuthoritativeAuditOutboxWriterMysqlRepository($pdo))->write(new AuthoritativeAuditOutboxWriteDTO('id', 'ADMIN', 1, 'update', 'doc', 1, 'LOW', self::DATA, 'corr', $at)),
            AuthoritativeAuditStorageException::class,
        ];
        yield 'AuditTrail' => [
            static fn(PDO $pdo, DateTimeImmutable $at) => (new AuditTrailWriterMysqlRepository($pdo))->write(new AuditTrailRecordDTO('id', 'USER', 1, 'view', 'doc', 1, null, null, null, null, null, null, null, null, null, null, self::DATA, $at)),
            AuditTrailStorageException::class,
        ];
        yield 'SecuritySignals' => [
            static fn(PDO $pdo, DateTimeImmutable $at) => (new SecuritySignalsWriterMysqlRepository($pdo))->write(new SecuritySignalRecordDTO('id', 'USER', 1, 'login', 'INFO', null, null, null, null, null, self::DATA, $at)),
            SecuritySignalsStorageException::class,
        ];
        yield 'BehaviorTrace' => [
            static fn(PDO $pdo, DateTimeImmutable $at) => (new BehaviorTraceWriterMysqlRepository($pdo))->write(new BehaviorTraceRecordDTO('id', 'update', null, null, 'USER', 1, null, null, null, null, null, self::DATA, $at)),
            BehaviorTraceStorageException::class,
        ];
        yield 'DiagnosticsTelemetry' => [
            static fn(PDO $pdo, DateTimeImmutable $at) => (new DiagnosticsTelemetryWriterMysqlRepository($pdo))->write(new DiagnosticsTelemetryRecordDTO('id', 'boot', 'INFO', 'USER', 1, null, null, null, null, null, null, self::DATA, $at)),
            DiagnosticsTelemetryStorageException::class,
        ];
        yield 'DeliveryOperations' => [
            static fn(PDO $pdo, DateTimeImmutable $at) => (new DeliveryOperationsWriterMysqlRepository($pdo))->write(new DeliveryOperationRecordDTO('id', 'email', 'send', null, null, null, null, 'sent', 0, null, null, null, null, null, null, null, null, self::DATA, $at)),
            DeliveryOperationsStorageException::class,
        ];
    }
}
