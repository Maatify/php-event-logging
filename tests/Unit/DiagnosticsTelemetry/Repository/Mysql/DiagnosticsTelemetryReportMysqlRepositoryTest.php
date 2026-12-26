<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\DiagnosticsTelemetry\Repository\Mysql;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Maatify\EventLogging\DiagnosticsTelemetry\Criteria\DiagnosticsTelemetryAdminQueryRequestDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\Exception\DiagnosticsTelemetryAdminQueryInvalidArgumentException;
use Maatify\EventLogging\DiagnosticsTelemetry\Exception\DiagnosticsTelemetryStorageException;
use Maatify\EventLogging\DiagnosticsTelemetry\Repository\Mysql\DiagnosticsTelemetryReportMysqlRepository;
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
#[CoversClass(DiagnosticsTelemetryReportMysqlRepository::class)]
#[CoversClass(DiagnosticsTelemetryAdminQueryInvalidArgumentException::class)]
final class DiagnosticsTelemetryReportMysqlRepositoryTest extends TestCase
{
    /** @param Closure(DiagnosticsTelemetryReportMysqlRepository): mixed $report */
    #[DataProvider('invalidArguments')]
    public function testAnInvalidArgumentIsRejectedBeforeAnyQuery(Closure $report, string $message): void
    {
        $pdo = new FakePdo();
        $caught = null;
        try {
            $report(new DiagnosticsTelemetryReportMysqlRepository($pdo));
        } catch (DiagnosticsTelemetryAdminQueryInvalidArgumentException $caught) {
        }

        $this->assertSame('Invalid DiagnosticsTelemetry Admin Query ' . $message, $caught?->getMessage());
        $this->assertSame([], $pdo->statements);
    }

    /** @return iterable<string, array{Closure(DiagnosticsTelemetryReportMysqlRepository): mixed, string}> */
    public static function invalidArguments(): iterable
    {
        $day = new DateTimeImmutable('2025-01-01T00:00Z');
        $missing = 'date range: a report needs after and before';
        foreach (['after' => new DiagnosticsTelemetryAdminQueryRequestDTO(before: $day), 'before' => new DiagnosticsTelemetryAdminQueryRequestDTO(after: $day)] as $name => $request) {
            yield "summary without $name" => [static fn(DiagnosticsTelemetryReportMysqlRepository $reports) => $reports->summarize($request), $missing];
            yield "trend without $name" => [static fn(DiagnosticsTelemetryReportMysqlRepository $reports) => $reports->trend($request, TrendIntervalEnum::DAY, new DateTimeZone('UTC')), $missing];
        }
        foreach ([-1, 0, 101] as $top) {
            yield "top $top" => [static fn(DiagnosticsTelemetryReportMysqlRepository $reports) => $reports->summarize(self::request(), $top), 'top: it must be from 1 to 100'];
        }
        $long = new DiagnosticsTelemetryAdminQueryRequestDTO(after: $day, before: $day->modify('+1000 days'));
        yield 'too many periods' => [static fn(DiagnosticsTelemetryReportMysqlRepository $reports) => $reports->trend($long, TrendIntervalEnum::DAY, new DateTimeZone('UTC')), 'date range: a trend can have at most 1000 periods'];
    }

    /** @param Closure(DiagnosticsTelemetryReportMysqlRepository): mixed $report */
    #[DataProvider('reports')]
    public function testADatabaseFailureIsAStorageException(Closure $report): void
    {
        $failure = new PDOException('gone away');
        $pdo = $this->createStub(PDO::class);
        $pdo->method('prepare')->willThrowException($failure);

        $caught = self::failureOf($report, $pdo);

        $this->assertSame('Failed to query DiagnosticsTelemetry records: gone away', $caught?->getMessage());
        $this->assertSame($failure, $caught->getPrevious());
    }

    /**
     * @param Closure(DiagnosticsTelemetryReportMysqlRepository): mixed $report
     * @param array<string, int|string|null> $row
     */
    #[DataProvider('invalidRows')]
    public function testAnInvalidRowIsAStorageException(Closure $report, array $row): void
    {
        $caught = self::failureOf($report, $this->returning($row));

        $this->assertStringStartsWith('Failed to map DiagnosticsTelemetry row: ', (string) $caught?->getMessage());
        $this->assertInstanceOf(RowHydrationException::class, $caught?->getPrevious());
    }

    /** @return iterable<string, array{Closure(DiagnosticsTelemetryReportMysqlRepository): mixed, array<string, int|string|null>}> */
    public static function invalidRows(): iterable
    {
        $valid = ['events' => 1, 'actors' => 1, 'period' => 1, 'event_key' => 'http.request', 'severity' => 'WARNING', 'route_name' => null, 'average_duration_ms' => null, 'longest_duration_ms' => null];
        foreach (self::reports() as $name => [$report]) {
            yield "$name with an invalid count" => [$report, ['events' => 'many'] + $valid];
        }
        foreach (['event_key', 'severity'] as $column) {
            yield "summary without $column" => [static fn(DiagnosticsTelemetryReportMysqlRepository $reports) => $reports->summarize(self::request()), [$column => null] + $valid];
        }
        foreach (['average_duration_ms', 'longest_duration_ms'] as $column) {
            yield "summary with an invalid $column" => [static fn(DiagnosticsTelemetryReportMysqlRepository $reports) => $reports->summarize(self::request()), [$column => '1.5'] + $valid];
        }
    }

    public function testOnlyTheRouteNameAndTheDurationsCanBeMissing(): void
    {
        $row = ['events' => 1, 'actors' => 1, 'event_key' => 'http.request', 'severity' => 'WARNING', 'route_name' => null, 'average_duration_ms' => null, 'longest_duration_ms' => null];

        $summary = (new DiagnosticsTelemetryReportMysqlRepository($this->returning($row)))->summarize(self::request());

        $this->assertSame(['http.request', null, null, 'WARNING', null], [$summary->topEventKeys[0]->value, $summary->topEventKeys[0]->averageDurationMs, $summary->topEventKeys[0]->longestDurationMs, $summary->topSeverities[0]->value, $summary->topRouteNames[0]->value]);
    }

    /** @return iterable<string, array{Closure(DiagnosticsTelemetryReportMysqlRepository): mixed}> */
    public static function reports(): iterable
    {
        yield 'summary' => [static fn(DiagnosticsTelemetryReportMysqlRepository $reports) => $reports->summarize(self::request())];
        yield 'trend' => [static fn(DiagnosticsTelemetryReportMysqlRepository $reports) => $reports->trend(self::request(), TrendIntervalEnum::DAY, new DateTimeZone('UTC'))];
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

    private static function request(): DiagnosticsTelemetryAdminQueryRequestDTO
    {
        return new DiagnosticsTelemetryAdminQueryRequestDTO(after: new DateTimeImmutable('2025-01-01T00:00Z'), before: new DateTimeImmutable('2025-01-02T00:00Z'));
    }

    /** @param Closure(DiagnosticsTelemetryReportMysqlRepository): mixed $report */
    private static function failureOf(Closure $report, PDO $pdo): ?DiagnosticsTelemetryStorageException
    {
        try {
            $report(new DiagnosticsTelemetryReportMysqlRepository($pdo));
        } catch (DiagnosticsTelemetryStorageException $caught) {
            return $caught;
        }

        return null;
    }
}
