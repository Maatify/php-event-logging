<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\DeliveryOperations\Repository\Mysql;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Maatify\EventLogging\DeliveryOperations\Criteria\DeliveryOperationsAdminQueryRequestDTO;
use Maatify\EventLogging\DeliveryOperations\Exception\DeliveryOperationsAdminQueryInvalidArgumentException;
use Maatify\EventLogging\DeliveryOperations\Exception\DeliveryOperationsStorageException;
use Maatify\EventLogging\DeliveryOperations\Repository\Mysql\DeliveryOperationsReportMysqlRepository;
use Maatify\EventLogging\DeliveryOperations\DTO\DeliveryOperationsChannelStatusCountDTO;
use Maatify\EventLogging\DeliveryOperations\DTO\DeliveryOperationsProviderStatusCountDTO;
use Maatify\EventLogging\Common\DTO\ValueCountDTO;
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
#[CoversClass(DeliveryOperationsReportMysqlRepository::class)]
#[CoversClass(DeliveryOperationsAdminQueryInvalidArgumentException::class)]
final class DeliveryOperationsReportMysqlRepositoryTest extends TestCase
{
    /** @param Closure(DeliveryOperationsReportMysqlRepository): mixed $report */
    #[DataProvider('invalidArguments')]
    public function testAnInvalidArgumentIsRejectedBeforeAnyQuery(Closure $report, string $message): void
    {
        $pdo = new FakePdo();
        $caught = null;
        try {
            $report(new DeliveryOperationsReportMysqlRepository($pdo));
        } catch (DeliveryOperationsAdminQueryInvalidArgumentException $caught) {
        }

        $this->assertSame('Invalid DeliveryOperations Admin Query ' . $message, $caught?->getMessage());
        $this->assertSame([], $pdo->statements);
    }

    /** @return iterable<string, array{Closure(DeliveryOperationsReportMysqlRepository): mixed, string}> */
    public static function invalidArguments(): iterable
    {
        $day = new DateTimeImmutable('2025-01-01T00:00Z');
        $missing = 'date range: a report needs after and before';
        foreach (['after' => new DeliveryOperationsAdminQueryRequestDTO(before: $day), 'before' => new DeliveryOperationsAdminQueryRequestDTO(after: $day)] as $name => $request) {
            yield "summary without $name" => [static fn(DeliveryOperationsReportMysqlRepository $reports) => $reports->summarize($request), $missing];
            yield "trend without $name" => [static fn(DeliveryOperationsReportMysqlRepository $reports) => $reports->trend($request, TrendIntervalEnum::DAY, new DateTimeZone('UTC')), $missing];
        }
        foreach ([-1, 0, 101] as $top) {
            yield "top $top" => [static fn(DeliveryOperationsReportMysqlRepository $reports) => $reports->summarize(self::request(), $top), 'top: it must be from 1 to 100'];
        }
        $long = new DeliveryOperationsAdminQueryRequestDTO(after: $day, before: $day->modify('+1000 days'));
        yield 'too many periods' => [static fn(DeliveryOperationsReportMysqlRepository $reports) => $reports->trend($long, TrendIntervalEnum::DAY, new DateTimeZone('UTC')), 'date range: a trend can have at most 1000 periods'];
    }

    /** @param Closure(DeliveryOperationsReportMysqlRepository): mixed $report */
    #[DataProvider('reports')]
    public function testADatabaseFailureIsAStorageException(Closure $report): void
    {
        $failure = new PDOException('gone away');
        $pdo = $this->createStub(PDO::class);
        $pdo->method('prepare')->willThrowException($failure);

        $caught = self::failureOf($report, $pdo);

        $this->assertSame('Failed to query DeliveryOperations records: gone away', $caught?->getMessage());
        $this->assertSame($failure, $caught->getPrevious());
    }

    /**
     * @param Closure(DeliveryOperationsReportMysqlRepository): mixed $report
     * @param array<string, int|string|null> $row
     */
    #[DataProvider('invalidRows')]
    public function testAnInvalidRowIsAStorageException(Closure $report, array $row): void
    {
        $caught = self::failureOf($report, $this->returning($row));

        $this->assertStringStartsWith('Failed to map DeliveryOperations row: ', (string) $caught?->getMessage());
        $this->assertInstanceOf(RowHydrationException::class, $caught?->getPrevious());
    }

    /** @return iterable<string, array{Closure(DeliveryOperationsReportMysqlRepository): mixed, array<string, int|string|null>}> */
    public static function invalidRows(): iterable
    {
        $valid = ['events' => 1, 'actors' => 1, 'period' => 1, 'status' => 'SENT', 'channel' => 'email', 'provider' => null, 'error_code' => null];
        foreach (self::reports() as $name => [$report]) {
            yield "$name with an invalid count" => [$report, ['events' => 'many'] + $valid];
        }
        foreach (['status', 'channel'] as $column) {
            yield "summary without $column" => [static fn(DeliveryOperationsReportMysqlRepository $reports) => $reports->summarize(self::request()), [$column => null] + $valid];
        }
    }

    public function testAMissingStatusIsRejectedInEachList(): void
    {
        $valid = ['events' => 1, 'actors' => 1, 'status' => 'SENT', 'channel' => 'email', 'provider' => null, 'error_code' => null];
        // The totals are the first query. The lists of statuses, channels and providers follow.
        foreach ([1, 2, 3] as $query) {
            $rows = array_fill(0, 5, $valid);
            $rows[$query]['status'] = null;

            $caught = self::failureOf(static fn(DeliveryOperationsReportMysqlRepository $reports) => $reports->summarize(self::request()), $this->returning(...$rows));

            $this->assertInstanceOf(RowHydrationException::class, $caught?->getPrevious());
        }
    }

    public function testOnlyTheProviderAndTheErrorCodeCanBeMissing(): void
    {
        $row = ['events' => 1, 'actors' => 1, 'status' => 'SENT', 'channel' => 'email', 'provider' => null, 'error_code' => null];

        $summary = (new DeliveryOperationsReportMysqlRepository($this->returning($row)))->summarize(self::request());

        $this->assertEquals([[new ValueCountDTO('SENT', 1)], [new DeliveryOperationsChannelStatusCountDTO('email', 'SENT', 1)], [new DeliveryOperationsProviderStatusCountDTO(null, 'SENT', 1)], [new ValueCountDTO(null, 1)]], [$summary->topStatuses, $summary->topChannelStatuses, $summary->topProviderStatuses, $summary->topErrorCodes]);
    }

    /** @return iterable<string, array{Closure(DeliveryOperationsReportMysqlRepository): mixed}> */
    public static function reports(): iterable
    {
        yield 'summary' => [static fn(DeliveryOperationsReportMysqlRepository $reports) => $reports->summarize(self::request())];
        yield 'trend' => [static fn(DeliveryOperationsReportMysqlRepository $reports) => $reports->trend(self::request(), TrendIntervalEnum::DAY, new DateTimeZone('UTC'))];
    }

    /** @param array<string, int|string|null> $rows The only row of each query. A single one is used for every query. */
    private function returning(array ...$rows): PDO
    {
        $statement = $this->createStub(PDOStatement::class);
        $statement->method('execute')->willReturn(true);
        $statement->method('errorCode')->willReturn(PDO::ERR_NONE);
        $statement->method('fetchAll')->willReturnCallback(static function () use (&$rows): array {
            return [count($rows) > 1 ? array_shift($rows) : current($rows)];
        });
        $pdo = $this->createStub(PDO::class);
        $pdo->method('prepare')->willReturn($statement);

        return $pdo;
    }

    private static function request(): DeliveryOperationsAdminQueryRequestDTO
    {
        return new DeliveryOperationsAdminQueryRequestDTO(after: new DateTimeImmutable('2025-01-01T00:00Z'), before: new DateTimeImmutable('2025-01-02T00:00Z'));
    }

    /** @param Closure(DeliveryOperationsReportMysqlRepository): mixed $report */
    private static function failureOf(Closure $report, PDO $pdo): ?DeliveryOperationsStorageException
    {
        try {
            $report(new DeliveryOperationsReportMysqlRepository($pdo));
        } catch (DeliveryOperationsStorageException $caught) {
            return $caught;
        }

        return null;
    }
}
