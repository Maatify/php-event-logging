<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\AuditTrail\Repository\Mysql;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Maatify\EventLogging\AuditTrail\Criteria\AuditTrailAdminQueryRequestDTO;
use Maatify\EventLogging\AuditTrail\Exception\AuditTrailAdminQueryInvalidArgumentException;
use Maatify\EventLogging\AuditTrail\Exception\AuditTrailStorageException;
use Maatify\EventLogging\AuditTrail\Repository\Mysql\AuditTrailReportMysqlRepository;
use Maatify\EventLogging\Common\Enum\TrendIntervalEnum;
use Maatify\EventLogging\Exception\RowHydrationException;
use Maatify\EventLogging\Tests\Support\FakePdo;
use PDO;
use PDOException;
use PDOStatement;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Checks the arguments and failures of the reports. The integration test checks their numbers. */
#[CoversClass(AuditTrailReportMysqlRepository::class)]
#[CoversClass(AuditTrailAdminQueryInvalidArgumentException::class)]
final class AuditTrailReportMysqlRepositoryTest extends TestCase
{
    /** @param Closure(AuditTrailReportMysqlRepository): mixed $report */
    #[DataProvider('invalidArguments')]
    public function testAnInvalidArgumentIsRejectedBeforeAnyQuery(Closure $report, string $message): void
    {
        $pdo = new FakePdo();
        $caught = null;
        try {
            $report(new AuditTrailReportMysqlRepository($pdo));
        } catch (AuditTrailAdminQueryInvalidArgumentException $caught) {
        }

        $this->assertSame('Invalid AuditTrail Admin Query ' . $message, $caught?->getMessage());
        $this->assertSame([], $pdo->statements);
    }

    /** @return iterable<string, array{Closure(AuditTrailReportMysqlRepository): mixed, string}> */
    public static function invalidArguments(): iterable
    {
        $day = new DateTimeImmutable('2025-01-01T00:00Z');
        $missing = 'date range: a report needs after and before';
        foreach (['after' => new AuditTrailAdminQueryRequestDTO(before: $day), 'before' => new AuditTrailAdminQueryRequestDTO(after: $day)] as $name => $request) {
            yield "summary without $name" => [static fn(AuditTrailReportMysqlRepository $reports) => $reports->summarize($request), $missing];
            yield "trend without $name" => [static fn(AuditTrailReportMysqlRepository $reports) => $reports->trend($request, TrendIntervalEnum::DAY, new DateTimeZone('UTC')), $missing];
        }
        foreach ([-1, 0, 101] as $top) {
            yield "top $top" => [static fn(AuditTrailReportMysqlRepository $reports) => $reports->summarize(self::request(), $top), 'top: it must be from 1 to 100'];
        }
        $long = new AuditTrailAdminQueryRequestDTO(after: $day, before: $day->modify('+1000 days'));
        yield 'too many periods' => [static fn(AuditTrailReportMysqlRepository $reports) => $reports->trend($long, TrendIntervalEnum::DAY, new DateTimeZone('UTC')), 'date range: a trend can have at most 1000 periods'];
    }

    /** @param Closure(AuditTrailReportMysqlRepository): mixed $report */
    #[DataProvider('reports')]
    public function testADatabaseFailureIsAStorageException(Closure $report): void
    {
        $failure = new PDOException('gone away');
        $pdo = $this->createStub(PDO::class);
        $pdo->method('prepare')->willThrowException($failure);

        $caught = self::failureOf($report, $pdo);

        $this->assertSame('Failed to query audit trail: gone away', $caught?->getMessage());
        $this->assertSame($failure, $caught->getPrevious());
    }

    /** @param Closure(AuditTrailReportMysqlRepository): mixed $report */
    #[DataProvider('reports')]
    public function testAnInvalidRowIsAStorageException(Closure $report): void
    {
        $statement = $this->createStub(PDOStatement::class);
        $statement->method('execute')->willReturn(true);
        $statement->method('errorCode')->willReturn(PDO::ERR_NONE);
        $statement->method('fetchAll')->willReturn([['events' => 'many', 'actors' => 1, 'period' => 1]]);
        $pdo = $this->createStub(PDO::class);
        $pdo->method('prepare')->willReturn($statement);

        $caught = self::failureOf($report, $pdo);

        $this->assertStringStartsWith('Failed to map audit trail row: ', (string) $caught?->getMessage());
        $this->assertInstanceOf(RowHydrationException::class, $caught?->getPrevious());
    }

    /** @return iterable<string, array{Closure(AuditTrailReportMysqlRepository): mixed}> */
    public static function reports(): iterable
    {
        yield 'summary' => [static fn(AuditTrailReportMysqlRepository $reports) => $reports->summarize(self::request())];
        yield 'trend' => [static fn(AuditTrailReportMysqlRepository $reports) => $reports->trend(self::request(), TrendIntervalEnum::DAY, new DateTimeZone('UTC'))];
    }

    private static function request(): AuditTrailAdminQueryRequestDTO
    {
        return new AuditTrailAdminQueryRequestDTO(after: new DateTimeImmutable('2025-01-01T00:00Z'), before: new DateTimeImmutable('2025-01-02T00:00Z'));
    }

    /** @param Closure(AuditTrailReportMysqlRepository): mixed $report */
    private static function failureOf(Closure $report, PDO $pdo): ?AuditTrailStorageException
    {
        try {
            $report(new AuditTrailReportMysqlRepository($pdo));
        } catch (AuditTrailStorageException $caught) {
            return $caught;
        }

        return null;
    }
}
