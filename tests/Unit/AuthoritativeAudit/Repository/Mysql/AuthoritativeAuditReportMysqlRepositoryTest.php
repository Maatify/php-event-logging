<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\AuthoritativeAudit\Repository\Mysql;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Maatify\EventLogging\AuthoritativeAudit\Criteria\AuthoritativeAuditAdminQueryRequestDTO;
use Maatify\EventLogging\AuthoritativeAudit\Exception\AuthoritativeAuditAdminQueryInvalidArgumentException;
use Maatify\EventLogging\AuthoritativeAudit\Exception\AuthoritativeAuditStorageException;
use Maatify\EventLogging\AuthoritativeAudit\Repository\Mysql\AuthoritativeAuditReportMysqlRepository;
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
#[CoversClass(AuthoritativeAuditReportMysqlRepository::class)]
#[CoversClass(AuthoritativeAuditAdminQueryInvalidArgumentException::class)]
final class AuthoritativeAuditReportMysqlRepositoryTest extends TestCase
{
    /** @param Closure(AuthoritativeAuditReportMysqlRepository): mixed $report */
    #[DataProvider('invalidArguments')]
    public function testAnInvalidArgumentIsRejectedBeforeAnyQuery(Closure $report, string $message): void
    {
        $pdo = new FakePdo();
        $caught = null;
        try {
            $report(new AuthoritativeAuditReportMysqlRepository($pdo));
        } catch (AuthoritativeAuditAdminQueryInvalidArgumentException $caught) {
        }

        $this->assertSame('Invalid AuthoritativeAudit Admin Query ' . $message, $caught?->getMessage());
        $this->assertSame([], $pdo->statements);
    }

    /** @return iterable<string, array{Closure(AuthoritativeAuditReportMysqlRepository): mixed, string}> */
    public static function invalidArguments(): iterable
    {
        $day = new DateTimeImmutable('2025-01-01T00:00Z');
        $missing = 'date range: a report needs after and before';
        foreach (['after' => new AuthoritativeAuditAdminQueryRequestDTO(before: $day), 'before' => new AuthoritativeAuditAdminQueryRequestDTO(after: $day)] as $name => $request) {
            yield "summary without $name" => [static fn(AuthoritativeAuditReportMysqlRepository $reports) => $reports->summarize($request), $missing];
            yield "trend without $name" => [static fn(AuthoritativeAuditReportMysqlRepository $reports) => $reports->trend($request, TrendIntervalEnum::DAY, new DateTimeZone('UTC')), $missing];
        }
        foreach ([-1, 0, 101] as $top) {
            yield "top $top" => [static fn(AuthoritativeAuditReportMysqlRepository $reports) => $reports->summarize(self::request(), $top), 'top: it must be from 1 to 100'];
        }
        $long = new AuthoritativeAuditAdminQueryRequestDTO(after: $day, before: $day->modify('+1000 days'));
        yield 'too many periods' => [static fn(AuthoritativeAuditReportMysqlRepository $reports) => $reports->trend($long, TrendIntervalEnum::DAY, new DateTimeZone('UTC')), 'date range: a trend can have at most 1000 periods'];
    }

    /** @param Closure(AuthoritativeAuditReportMysqlRepository): mixed $report */
    #[DataProvider('reports')]
    public function testADatabaseFailureIsAStorageException(Closure $report): void
    {
        $failure = new PDOException('gone away');
        $pdo = $this->createStub(PDO::class);
        $pdo->method('prepare')->willThrowException($failure);

        $caught = self::failureOf($report, $pdo);

        $this->assertSame('Failed to query AuthoritativeAudit records: gone away', $caught?->getMessage());
        $this->assertSame($failure, $caught->getPrevious());
    }

    /**
     * @param Closure(AuthoritativeAuditReportMysqlRepository): mixed $report
     * @param array<string, int|string|null> $row
     */
    #[DataProvider('invalidRows')]
    public function testAnInvalidRowIsAStorageException(Closure $report, array $row): void
    {
        $caught = self::failureOf($report, $this->returning($row));

        $this->assertStringStartsWith('Failed to map AuthoritativeAudit row: ', (string) $caught?->getMessage());
        $this->assertInstanceOf(RowHydrationException::class, $caught?->getPrevious());
    }

    /** @return iterable<string, array{Closure(AuthoritativeAuditReportMysqlRepository): mixed, array<string, int|string|null>}> */
    public static function invalidRows(): iterable
    {
        $valid = ['events' => 1, 'actors' => 1, 'period' => 1, 'action' => 'role.assign', 'risk_level' => 'HIGH', 'actor_type' => 'user', 'actor_id' => null, 'target_type' => 'user'];
        foreach (self::reports() as $name => [$report]) {
            yield "$name with an invalid count" => [$report, ['events' => 'many'] + $valid];
        }
        foreach (['action', 'risk_level', 'actor_type', 'target_type'] as $column) {
            yield "summary without $column" => [static fn(AuthoritativeAuditReportMysqlRepository $reports) => $reports->summarize(self::request()), [$column => null] + $valid];
        }
    }

    public function testOnlyTheActorIdCanBeMissing(): void
    {
        $row = ['events' => 1, 'actors' => 1, 'action' => 'role.assign', 'risk_level' => 'HIGH', 'actor_type' => 'user', 'actor_id' => null, 'target_type' => 'user'];

        $summary = (new AuthoritativeAuditReportMysqlRepository($this->returning($row)))->summarize(self::request());

        $this->assertSame(['role.assign', 'HIGH', null, 'user'], [$summary->topActions[0]->value, $summary->topRiskLevels[0]->value, $summary->topActors[0]->actorId, $summary->topTargetTypes[0]->value]);
    }

    /** @return iterable<string, array{Closure(AuthoritativeAuditReportMysqlRepository): mixed}> */
    public static function reports(): iterable
    {
        yield 'summary' => [static fn(AuthoritativeAuditReportMysqlRepository $reports) => $reports->summarize(self::request())];
        yield 'trend' => [static fn(AuthoritativeAuditReportMysqlRepository $reports) => $reports->trend(self::request(), TrendIntervalEnum::DAY, new DateTimeZone('UTC'))];
    }

    /** @param array<string, int|string|null> $row The only row of every query. */
    private function returning(array $row): PDO
    {
        $statement = $this->createStub(PDOStatement::class);
        $statement->method('execute')->willReturn(true);
        $statement->method('errorCode')->willReturn(PDO::ERR_NONE);
        $statement->method('fetchAll')->willReturn([$row]);
        $pdo = $this->createStub(PDO::class);
        $pdo->method('prepare')->willReturn($statement);

        return $pdo;
    }

    private static function request(): AuthoritativeAuditAdminQueryRequestDTO
    {
        return new AuthoritativeAuditAdminQueryRequestDTO(after: new DateTimeImmutable('2025-01-01T00:00Z'), before: new DateTimeImmutable('2025-01-02T00:00Z'));
    }

    /** @param Closure(AuthoritativeAuditReportMysqlRepository): mixed $report */
    private static function failureOf(Closure $report, PDO $pdo): ?AuthoritativeAuditStorageException
    {
        try {
            $report(new AuthoritativeAuditReportMysqlRepository($pdo));
        } catch (AuthoritativeAuditStorageException $caught) {
            return $caught;
        }

        return null;
    }
}
