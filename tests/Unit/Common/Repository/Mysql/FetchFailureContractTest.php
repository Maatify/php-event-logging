<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\Common\Repository\Mysql;

use Closure;
use Maatify\EventLogging\AuditTrail\Criteria\AuditTrailQueryDTO;
use Maatify\EventLogging\AuditTrail\Exception\AuditTrailStorageException;
use Maatify\EventLogging\AuditTrail\Repository\Mysql\AuditTrailQueryMysqlRepository;
use Maatify\EventLogging\AuthoritativeAudit\Criteria\AuthoritativeAuditQueryDTO;
use Maatify\EventLogging\AuthoritativeAudit\Exception\AuthoritativeAuditStorageException;
use Maatify\EventLogging\AuthoritativeAudit\Repository\Mysql\AuthoritativeAuditQueryMysqlRepository;
use Maatify\EventLogging\BehaviorTrace\Criteria\BehaviorTraceQueryDTO;
use Maatify\EventLogging\BehaviorTrace\Exception\BehaviorTraceStorageException;
use Maatify\EventLogging\BehaviorTrace\Repository\Mysql\BehaviorTraceQueryMysqlRepository;
use Maatify\EventLogging\DeliveryOperations\Criteria\DeliveryOperationsQueryDTO;
use Maatify\EventLogging\DeliveryOperations\Exception\DeliveryOperationsStorageException;
use Maatify\EventLogging\DeliveryOperations\Repository\Mysql\DeliveryOperationsQueryMysqlRepository;
use Maatify\EventLogging\DiagnosticsTelemetry\Criteria\DiagnosticsTelemetryQueryDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\Exception\DiagnosticsTelemetryStorageException;
use Maatify\EventLogging\DiagnosticsTelemetry\Repository\Mysql\DiagnosticsTelemetryQueryMysqlRepository;
use Maatify\EventLogging\SecuritySignals\Criteria\SecuritySignalsQueryDTO;
use Maatify\EventLogging\SecuritySignals\Exception\SecuritySignalsStorageException;
use Maatify\EventLogging\SecuritySignals\Repository\Mysql\SecuritySignalsQueryMysqlRepository;
use PDO;
use PDOException;
use PDOStatement;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Throwable;

/** A fetch that only returns false or an empty list must not look like the end of the result. */
#[CoversNothing]
final class FetchFailureContractTest extends TestCase
{
    /**
     * @param Closure(PDO): iterable<object> $read
     * @param class-string<Throwable> $storageException
     */
    #[DataProvider('reads')]
    public function testAFailedFetchIsAStorageFailure(Closure $read, string $storageException): void
    {
        try {
            iterator_to_array($read($this->pdo('70100')));
        } catch (Throwable $exception) {
            $this->assertInstanceOf($storageException, $exception);
            $previous = $exception->getPrevious();
            $this->assertInstanceOf(PDOException::class, $previous);
            $this->assertSame('Statement fetch failed: SQLSTATE[70100] Query was interrupted', $previous->getMessage());
            $this->assertSame(['70100', 1317, 'Query was interrupted'], $previous->errorInfo);

            return;
        }

        $this->fail('The failed fetch was reported as a complete result.');
    }

    /** @param Closure(PDO): iterable<object> $read */
    #[DataProvider('reads')]
    public function testTheEndOfTheResultIsNotAFailure(Closure $read): void
    {
        $this->assertSame([], iterator_to_array($read($this->pdo('00000'))));
    }

    /** @return iterable<string, array{Closure(PDO): iterable<object>, class-string<Throwable>}> */
    public static function reads(): iterable
    {
        yield 'AuditTrail find' => [static fn(PDO $pdo): array => (new AuditTrailQueryMysqlRepository($pdo))->find(new AuditTrailQueryDTO()), AuditTrailStorageException::class];
        yield 'AuditTrail read' => [static fn(PDO $pdo): iterable => (new AuditTrailQueryMysqlRepository($pdo))->read(null), AuditTrailStorageException::class];
        yield 'AuthoritativeAudit find' => [static fn(PDO $pdo): array => (new AuthoritativeAuditQueryMysqlRepository($pdo))->find(new AuthoritativeAuditQueryDTO()), AuthoritativeAuditStorageException::class];
        yield 'AuthoritativeAudit read' => [static fn(PDO $pdo): iterable => (new AuthoritativeAuditQueryMysqlRepository($pdo))->read(null), AuthoritativeAuditStorageException::class];
        yield 'BehaviorTrace find' => [static fn(PDO $pdo): array => (new BehaviorTraceQueryMysqlRepository($pdo))->find(new BehaviorTraceQueryDTO()), BehaviorTraceStorageException::class];
        yield 'BehaviorTrace read' => [static fn(PDO $pdo): iterable => (new BehaviorTraceQueryMysqlRepository($pdo))->read(null), BehaviorTraceStorageException::class];
        yield 'DeliveryOperations find' => [static fn(PDO $pdo): array => (new DeliveryOperationsQueryMysqlRepository($pdo))->find(new DeliveryOperationsQueryDTO()), DeliveryOperationsStorageException::class];
        yield 'DeliveryOperations read' => [static fn(PDO $pdo): iterable => (new DeliveryOperationsQueryMysqlRepository($pdo))->read(null), DeliveryOperationsStorageException::class];
        yield 'DiagnosticsTelemetry find' => [static fn(PDO $pdo): array => (new DiagnosticsTelemetryQueryMysqlRepository($pdo))->find(new DiagnosticsTelemetryQueryDTO()), DiagnosticsTelemetryStorageException::class];
        yield 'DiagnosticsTelemetry read' => [static fn(PDO $pdo): iterable => (new DiagnosticsTelemetryQueryMysqlRepository($pdo))->read(null), DiagnosticsTelemetryStorageException::class];
        yield 'SecuritySignals find' => [static fn(PDO $pdo): array => (new SecuritySignalsQueryMysqlRepository($pdo))->find(new SecuritySignalsQueryDTO()), SecuritySignalsStorageException::class];
        yield 'SecuritySignals read' => [static fn(PDO $pdo): iterable => (new SecuritySignalsQueryMysqlRepository($pdo))->read(null), SecuritySignalsStorageException::class];
    }

    private function pdo(string $sqlState): PDO
    {
        $statement = $this->createMock(PDOStatement::class);
        $statement->method('execute')->willReturn(true);
        $statement->method('fetch')->willReturn(false);
        $statement->method('fetchAll')->willReturn([]);
        $statement->method('errorCode')->willReturn($sqlState);
        $statement->method('errorInfo')->willReturn([$sqlState, 1317, 'Query was interrupted']);
        $pdo = $this->createMock(PDO::class);
        $pdo->method('prepare')->willReturn($statement);

        return $pdo;
    }
}
