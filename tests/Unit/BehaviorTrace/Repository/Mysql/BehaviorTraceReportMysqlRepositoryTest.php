<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\BehaviorTrace\Repository\Mysql;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Maatify\EventLogging\BehaviorTrace\Criteria\BehaviorTraceAdminQueryRequestDTO;
use Maatify\EventLogging\BehaviorTrace\Exception\BehaviorTraceAdminQueryInvalidArgumentException;
use Maatify\EventLogging\BehaviorTrace\Exception\BehaviorTraceStorageException;
use Maatify\EventLogging\BehaviorTrace\Repository\Mysql\BehaviorTraceReportMysqlRepository;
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
#[CoversClass(BehaviorTraceReportMysqlRepository::class)]
#[CoversClass(BehaviorTraceAdminQueryInvalidArgumentException::class)]
final class BehaviorTraceReportMysqlRepositoryTest extends TestCase
{
    /** @param Closure(BehaviorTraceReportMysqlRepository): mixed $report */
    #[DataProvider('invalidArguments')]
    public function testAnInvalidArgumentIsRejectedBeforeAnyQuery(Closure $report, string $message): void
    {
        $pdo = new FakePdo();
        $caught = null;
        try {
            $report(new BehaviorTraceReportMysqlRepository($pdo));
        } catch (BehaviorTraceAdminQueryInvalidArgumentException $caught) {
        }

        $this->assertSame('Invalid BehaviorTrace Admin Query ' . $message, $caught?->getMessage());
        $this->assertSame([], $pdo->statements);
    }

    /** @return iterable<string, array{Closure(BehaviorTraceReportMysqlRepository): mixed, string}> */
    public static function invalidArguments(): iterable
    {
        $day = new DateTimeImmutable('2025-01-01T00:00Z');
        $missing = 'date range: a report needs after and before';
        foreach (['after' => new BehaviorTraceAdminQueryRequestDTO(before: $day), 'before' => new BehaviorTraceAdminQueryRequestDTO(after: $day)] as $name => $request) {
            yield "summary without $name" => [static fn(BehaviorTraceReportMysqlRepository $reports) => $reports->summarize($request), $missing];
            yield "trend without $name" => [static fn(BehaviorTraceReportMysqlRepository $reports) => $reports->trend($request, TrendIntervalEnum::DAY, new DateTimeZone('UTC')), $missing];
        }
        foreach ([-1, 0, 101] as $top) {
            yield "top $top" => [static fn(BehaviorTraceReportMysqlRepository $reports) => $reports->summarize(self::request(), $top), 'top: it must be from 1 to 100'];
        }
        $long = new BehaviorTraceAdminQueryRequestDTO(after: $day, before: $day->modify('+1000 days'));
        yield 'too many periods' => [static fn(BehaviorTraceReportMysqlRepository $reports) => $reports->trend($long, TrendIntervalEnum::DAY, new DateTimeZone('UTC')), 'date range: a trend can have at most 1000 periods'];
    }

    /** @param Closure(BehaviorTraceReportMysqlRepository): mixed $report */
    #[DataProvider('reports')]
    public function testADatabaseFailureIsAStorageException(Closure $report): void
    {
        $failure = new PDOException('gone away');
        $pdo = $this->createStub(PDO::class);
        $pdo->method('prepare')->willThrowException($failure);

        $caught = self::failureOf($report, $pdo);

        $this->assertSame('Failed to query BehaviorTrace records: gone away', $caught?->getMessage());
        $this->assertSame($failure, $caught->getPrevious());
    }

    /**
     * @param Closure(BehaviorTraceReportMysqlRepository): mixed $report
     * @param array<string, int|string|null> $row
     */
    #[DataProvider('invalidRows')]
    public function testAnInvalidRowIsAStorageException(Closure $report, array $row): void
    {
        $caught = self::failureOf($report, $this->returning($row));

        $this->assertStringStartsWith('Failed to map BehaviorTrace row: ', (string) $caught?->getMessage());
        $this->assertInstanceOf(RowHydrationException::class, $caught?->getPrevious());
    }

    /** @return iterable<string, array{Closure(BehaviorTraceReportMysqlRepository): mixed, array<string, int|string|null>}> */
    public static function invalidRows(): iterable
    {
        $valid = ['events' => 1, 'actors' => 1, 'period' => 1, 'action' => 'create', 'actor_type' => 'user', 'actor_id' => null, 'entity_type' => null];
        foreach (self::reports() as $name => [$report]) {
            yield "$name with an invalid count" => [$report, ['events' => 'many'] + $valid];
        }
        foreach (['action', 'actor_type'] as $column) {
            yield "summary without $column" => [static fn(BehaviorTraceReportMysqlRepository $reports) => $reports->summarize(self::request()), [$column => null] + $valid];
        }
    }

    public function testOnlyTheEntityTypeAndActorIdCanBeMissing(): void
    {
        $row = ['events' => 1, 'actors' => 1, 'action' => 'create', 'actor_type' => 'user', 'actor_id' => null, 'entity_type' => null];

        $summary = (new BehaviorTraceReportMysqlRepository($this->returning($row)))->summarize(self::request());

        $this->assertSame(['create', null, null], [$summary->topActions[0]->value, $summary->topActors[0]->actorId, $summary->topEntityTypes[0]->value]);
    }

    /** @return iterable<string, array{Closure(BehaviorTraceReportMysqlRepository): mixed}> */
    public static function reports(): iterable
    {
        yield 'summary' => [static fn(BehaviorTraceReportMysqlRepository $reports) => $reports->summarize(self::request())];
        yield 'trend' => [static fn(BehaviorTraceReportMysqlRepository $reports) => $reports->trend(self::request(), TrendIntervalEnum::DAY, new DateTimeZone('UTC'))];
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

    private static function request(): BehaviorTraceAdminQueryRequestDTO
    {
        return new BehaviorTraceAdminQueryRequestDTO(after: new DateTimeImmutable('2025-01-01T00:00Z'), before: new DateTimeImmutable('2025-01-02T00:00Z'));
    }

    /** @param Closure(BehaviorTraceReportMysqlRepository): mixed $report */
    private static function failureOf(Closure $report, PDO $pdo): ?BehaviorTraceStorageException
    {
        try {
            $report(new BehaviorTraceReportMysqlRepository($pdo));
        } catch (BehaviorTraceStorageException $caught) {
            return $caught;
        }

        return null;
    }
}
