<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\SecuritySignals\Repository\Mysql;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Maatify\EventLogging\SecuritySignals\Criteria\SecuritySignalsAdminQueryRequestDTO;
use Maatify\EventLogging\SecuritySignals\Exception\SecuritySignalsAdminQueryInvalidArgumentException;
use Maatify\EventLogging\SecuritySignals\Exception\SecuritySignalsStorageException;
use Maatify\EventLogging\SecuritySignals\Repository\Mysql\SecuritySignalsReportMysqlRepository;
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
#[CoversClass(SecuritySignalsReportMysqlRepository::class)]
#[CoversClass(SecuritySignalsAdminQueryInvalidArgumentException::class)]
final class SecuritySignalsReportMysqlRepositoryTest extends TestCase
{
    /** @param Closure(SecuritySignalsReportMysqlRepository): mixed $report */
    #[DataProvider('invalidArguments')]
    public function testAnInvalidArgumentIsRejectedBeforeAnyQuery(Closure $report, string $message): void
    {
        $pdo = new FakePdo();
        $caught = null;
        try {
            $report(new SecuritySignalsReportMysqlRepository($pdo));
        } catch (SecuritySignalsAdminQueryInvalidArgumentException $caught) {
        }

        $this->assertSame('Invalid SecuritySignals Admin Query ' . $message, $caught?->getMessage());
        $this->assertSame([], $pdo->statements);
    }

    /** @return iterable<string, array{Closure(SecuritySignalsReportMysqlRepository): mixed, string}> */
    public static function invalidArguments(): iterable
    {
        $day = new DateTimeImmutable('2025-01-01T00:00Z');
        $missing = 'date range: a report needs after and before';
        foreach (['after' => new SecuritySignalsAdminQueryRequestDTO(before: $day), 'before' => new SecuritySignalsAdminQueryRequestDTO(after: $day)] as $name => $request) {
            yield "summary without $name" => [static fn(SecuritySignalsReportMysqlRepository $reports) => $reports->summarize($request), $missing];
            yield "trend without $name" => [static fn(SecuritySignalsReportMysqlRepository $reports) => $reports->trend($request, TrendIntervalEnum::DAY, new DateTimeZone('UTC')), $missing];
        }
        foreach ([-1, 0, 101] as $top) {
            yield "top $top" => [static fn(SecuritySignalsReportMysqlRepository $reports) => $reports->summarize(self::request(), $top), 'top: it must be from 1 to 100'];
        }
        $long = new SecuritySignalsAdminQueryRequestDTO(after: $day, before: $day->modify('+1000 days'));
        yield 'too many periods' => [static fn(SecuritySignalsReportMysqlRepository $reports) => $reports->trend($long, TrendIntervalEnum::DAY, new DateTimeZone('UTC')), 'date range: a trend can have at most 1000 periods'];
    }

    /** @param Closure(SecuritySignalsReportMysqlRepository): mixed $report */
    #[DataProvider('reports')]
    public function testADatabaseFailureIsAStorageException(Closure $report): void
    {
        $failure = new PDOException('gone away');
        $pdo = $this->createStub(PDO::class);
        $pdo->method('prepare')->willThrowException($failure);

        $caught = self::failureOf($report, $pdo);

        $this->assertSame('Failed to query SecuritySignals records: gone away', $caught?->getMessage());
        $this->assertSame($failure, $caught->getPrevious());
    }

    /**
     * @param Closure(SecuritySignalsReportMysqlRepository): mixed $report
     * @param array<string, int|string|null> $row
     */
    #[DataProvider('invalidRows')]
    public function testAnInvalidRowIsAStorageException(Closure $report, array $row): void
    {
        $caught = self::failureOf($report, $this->returning($row));

        $this->assertStringStartsWith('Failed to map SecuritySignals row: ', (string) $caught?->getMessage());
        $this->assertInstanceOf(RowHydrationException::class, $caught?->getPrevious());
    }

    /** @return iterable<string, array{Closure(SecuritySignalsReportMysqlRepository): mixed, array<string, int|string|null>}> */
    public static function invalidRows(): iterable
    {
        $valid = ['events' => 1, 'actors' => 1, 'period' => 1, 'signal_type' => 'login_failed', 'severity' => 'WARNING', 'actor_type' => 'user', 'actor_id' => null, 'ip_address' => null];
        foreach (self::reports() as $name => [$report]) {
            yield "$name with an invalid count" => [$report, ['events' => 'many'] + $valid];
        }
        foreach (['signal_type', 'severity', 'actor_type'] as $column) {
            yield "summary without $column" => [static fn(SecuritySignalsReportMysqlRepository $reports) => $reports->summarize(self::request()), [$column => null] + $valid];
        }
    }

    public function testOnlyTheIpAddressAndActorIdCanBeMissing(): void
    {
        $row = ['events' => 1, 'actors' => 1, 'signal_type' => 'login_failed', 'severity' => 'WARNING', 'actor_type' => 'user', 'actor_id' => null, 'ip_address' => null];

        $summary = (new SecuritySignalsReportMysqlRepository($this->returning($row)))->summarize(self::request());

        $this->assertSame(['login_failed', 'WARNING', null, null], [$summary->topSignalTypes[0]->value, $summary->topSeverities[0]->value, $summary->topActors[0]->actorId, $summary->topIpAddresses[0]->value]);
    }

    /** @return iterable<string, array{Closure(SecuritySignalsReportMysqlRepository): mixed}> */
    public static function reports(): iterable
    {
        yield 'summary' => [static fn(SecuritySignalsReportMysqlRepository $reports) => $reports->summarize(self::request())];
        yield 'trend' => [static fn(SecuritySignalsReportMysqlRepository $reports) => $reports->trend(self::request(), TrendIntervalEnum::DAY, new DateTimeZone('UTC'))];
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

    private static function request(): SecuritySignalsAdminQueryRequestDTO
    {
        return new SecuritySignalsAdminQueryRequestDTO(after: new DateTimeImmutable('2025-01-01T00:00Z'), before: new DateTimeImmutable('2025-01-02T00:00Z'));
    }

    /** @param Closure(SecuritySignalsReportMysqlRepository): mixed $report */
    private static function failureOf(Closure $report, PDO $pdo): ?SecuritySignalsStorageException
    {
        try {
            $report(new SecuritySignalsReportMysqlRepository($pdo));
        } catch (SecuritySignalsStorageException $caught) {
            return $caught;
        }

        return null;
    }
}
