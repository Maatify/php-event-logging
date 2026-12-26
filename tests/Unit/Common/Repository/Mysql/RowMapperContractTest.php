<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\Common\Repository\Mysql;

use Closure;
use DateTimeImmutable;
use Maatify\EventLogging\AuditTrail\Mapper\AuditTrailRowMapper;
use Maatify\EventLogging\AuthoritativeAudit\Mapper\AuthoritativeAuditRowMapper;
use Maatify\EventLogging\BehaviorTrace\Mapper\BehaviorTraceRowMapper;
use Maatify\EventLogging\Common\Repository\Mysql\RowReader;
use Maatify\EventLogging\DeliveryOperations\Mapper\DeliveryOperationsRowMapper;
use Maatify\EventLogging\DiagnosticsTelemetry\Mapper\DiagnosticsTelemetryRowMapper;
use Maatify\EventLogging\Exception\RowHydrationException;
use Maatify\EventLogging\SecuritySignals\Mapper\SecuritySignalsRowMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(RowReader::class)]
#[CoversClass(RowHydrationException::class)]
final class RowMapperContractTest extends TestCase
{
    /**
     * @param Closure(array<string, mixed>): object $map
     * @param array<string, mixed> $row
     */
    #[DataProvider('requiredColumns')]
    public function testARequiredColumnIsNeverInvented(Closure $map, array $row, string $column): void
    {
        $this->expectException(RowHydrationException::class);
        $this->expectExceptionMessage(sprintf('Column "%s" is missing or invalid.', $column));

        $map($row);
    }

    /** @return iterable<string, array{Closure(array<string, mixed>): object, array<string, mixed>, string}> */
    public static function requiredColumns(): iterable
    {
        foreach (self::mappers() as $domain => [$map, $required]) {
            foreach ($required as $column => $ignored) {
                yield "$domain $column null" => [$map, [$column => null] + $required, $column];
                yield "$domain $column wrong type" => [$map, [$column => []] + $required, $column];
            }
            yield "$domain invalid date" => [$map, ['occurred_at' => 'not a date'] + $required, 'occurred_at'];
            yield "$domain empty date" => [$map, ['occurred_at' => ''] + $required, 'occurred_at'];
        }
    }

    /**
     * @param Closure(array<string, mixed>): object $map
     * @param array<string, mixed> $row
     * @param array<mixed>|null $expected
     */
    #[DataProvider('jsonValues')]
    public function testJsonObjectsAndListsKeepTheirShape(Closure $map, array $row, string $property, ?array $expected): void
    {
        $dto = get_object_vars($map($row));

        $this->assertArrayHasKey($property, $dto);
        $this->assertSame($expected, $dto[$property]);
    }

    /** @return iterable<string, array{Closure(array<string, mixed>): object, array<string, mixed>, string, array<mixed>|null}> */
    public static function jsonValues(): iterable
    {
        foreach (self::mappers() as $domain => [$map, $required]) {
            $name = $domain === 'AuthoritativeAudit' ? 'changes' : 'metadata';
            yield "$domain object" => [$map, [$name => '{"a":{"b":1}}'] + $required, $name, ['a' => ['b' => 1]]];
            yield "$domain list" => [$map, [$name => '["x","y"]'] + $required, $name, ['x', 'y']];
            yield "$domain numeric keys" => [$map, [$name => '{"1":"a","b":"c"}'] + $required, $name, [1 => 'a', 'b' => 'c']];
            yield "$domain empty" => [$map, [$name => '{}'] + $required, $name, []];
            yield "$domain null" => [$map, [$name => null] + $required, $name, null];
            yield "$domain scalar" => [$map, [$name => '"text"'] + $required, $name, null];
            yield "$domain undecodable" => [$map, [$name => '{bad'] + $required, $name, null];
        }
    }

    #[DataProvider('unrepresentableIntegers')]
    public function testAnIntegerThatCannotBeRepresentedIsRejected(mixed $value): void
    {
        foreach (self::mappers() as $domain => [$map, $required]) {
            $this->assertRejected($map, ['id' => $value] + $required, 'id', $domain);
        }
    }

    /** @return iterable<string, array{mixed}> */
    public static function unrepresentableIntegers(): iterable
    {
        yield 'fraction' => ['1.5'];
        yield 'exponent' => ['1e3'];
        yield 'above PHP_INT_MAX' => ['9223372036854775808'];
        yield 'BIGINT UNSIGNED maximum' => ['18446744073709551615'];
        yield 'below PHP_INT_MIN' => ['-9223372036854775809'];
        yield 'surrounding space' => [' 1'];
        yield 'text' => ['abc'];
        yield 'empty string' => [''];
        yield 'float' => [1.5];
        yield 'boolean' => [true];
    }

    #[DataProvider('representableIntegers')]
    public function testAStoredIntegerKeepsItsValue(int|string $value, int $expected): void
    {
        foreach (self::mappers() as $domain => [$map, $required]) {
            $this->assertSame($expected, get_object_vars($map(['id' => $value] + $required))['id'], $domain);
        }
    }

    /** @return iterable<string, array{int|string, int}> */
    public static function representableIntegers(): iterable
    {
        yield 'integer' => [7, 7];
        yield 'numeric string' => ['7', 7];
        yield 'zero' => ['0', 0];
        yield 'PHP_INT_MAX' => ['9223372036854775807', PHP_INT_MAX];
        yield 'PHP_INT_MIN' => ['-9223372036854775808', PHP_INT_MIN];
    }

    public function testAHostIdIsReadAsTextAndNeverLost(): void
    {
        foreach (self::mappers() as $domain => [$map, $required]) {
            // An integer comes from a table that still has the old column type.
            foreach ([['0195f3b2-7c1e', '0195f3b2-7c1e'], ['007', '007'], [7, '7'], [null, null]] as [$stored, $expected]) {
                $this->assertSame($expected, get_object_vars($map(['actor_id' => $stored] + $required))['actorId'], $domain);
            }
            foreach ([1.5, true, []] as $value) {
                $this->assertRejected($map, ['actor_id' => $value] + $required, 'actor_id', $domain);
            }
        }
    }

    #[DataProvider('invalidDates')]
    public function testADateThatIsNotAStoredInstantIsRejected(mixed $value): void
    {
        foreach (self::mappers() as $domain => [$map, $required]) {
            $this->assertRejected($map, ['occurred_at' => $value] + $required, 'occurred_at', $domain);
        }

        [$map, $required] = self::mappers()['DeliveryOperations'];
        $this->assertRejected($map, ['scheduled_at' => $value] + $required, 'scheduled_at', 'optional date');
    }

    /** @return iterable<string, array{mixed}> */
    public static function invalidDates(): iterable
    {
        yield 'text' => ['not a date'];
        yield 'relative' => ['now'];
        yield 'relative offset' => ['2024-01-01 12:00:00 +1 day'];
        yield 'day that does not exist' => ['2024-02-30 12:00:00.000000'];
        yield 'zero date' => ['0000-00-00 00:00:00.000000'];
        yield 'zero month' => ['2024-00-10 00:00:00.000000'];
        yield 'hour that does not exist' => ['2024-01-01 24:00:00.000000'];
        yield 'date without time' => ['2024-01-01'];
        yield 'not a string' => [1704110400];
    }

    public function testAStoredDateIsReadAsUtcWithItsMicroseconds(): void
    {
        [$map, $required] = self::mappers()['DeliveryOperations'];
        $dto = get_object_vars($map(['scheduled_at' => '2024-02-29 23:59:59', 'completed_at' => null] + $required));

        $this->assertInstanceOf(DateTimeImmutable::class, $dto['occurredAt']);
        $this->assertSame('2024-01-01T12:00:00.123456+00:00', $dto['occurredAt']->format('Y-m-d\TH:i:s.uP'));
        $this->assertInstanceOf(DateTimeImmutable::class, $dto['scheduledAt']);
        $this->assertSame('2024-02-29T23:59:59.000000+00:00', $dto['scheduledAt']->format('Y-m-d\TH:i:s.uP'));
        $this->assertNull($dto['completedAt']);
        $this->assertSame(0, $dto['attemptNo']);
    }

    /**
     * @param Closure(array<string, mixed>): object $map
     * @param array<string, mixed> $row
     */
    private function assertRejected(Closure $map, array $row, string $column, string $case): void
    {
        try {
            $map($row);
        } catch (RowHydrationException $exception) {
            $this->assertSame(sprintf('Column "%s" is missing or invalid.', $column), $exception->getMessage(), $case);

            return;
        }

        $this->fail("$case: $column was accepted.");
    }

    /** @return array<string, array{Closure(array<string, mixed>): object, array<string, int|string>}> */
    private static function mappers(): array
    {
        $common = ['id' => 1, 'event_id' => 'evt', 'occurred_at' => '2024-01-01 12:00:00.123456'];
        $rows = [
            'AuditTrail' => $common + ['actor_type' => 'USER', 'event_key' => 'view', 'entity_type' => 'doc'],
            'AuthoritativeAudit' => $common + ['actor_type' => 'USER', 'action' => 'update', 'target_type' => 'doc', 'risk_level' => 'LOW'],
            'BehaviorTrace' => $common + ['actor_type' => 'USER', 'action' => 'update'],
            'DeliveryOperations' => $common + ['channel' => 'email', 'operation_type' => 'send', 'status' => 'sent', 'attempt_no' => 0],
            'DiagnosticsTelemetry' => $common + ['actor_type' => 'USER', 'event_key' => 'boot', 'severity' => 'INFO'],
            'SecuritySignals' => $common + ['actor_type' => 'USER', 'signal_type' => 'login', 'severity' => 'INFO'],
        ];

        return [
            'AuditTrail' => [(new AuditTrailRowMapper())->map(...), $rows['AuditTrail']],
            'AuthoritativeAudit' => [(new AuthoritativeAuditRowMapper())->map(...), $rows['AuthoritativeAudit']],
            'BehaviorTrace' => [(new BehaviorTraceRowMapper())->map(...), $rows['BehaviorTrace']],
            'DeliveryOperations' => [(new DeliveryOperationsRowMapper())->map(...), $rows['DeliveryOperations']],
            'DiagnosticsTelemetry' => [(new DiagnosticsTelemetryRowMapper())->map(...), $rows['DiagnosticsTelemetry']],
            'SecuritySignals' => [(new SecuritySignalsRowMapper())->map(...), $rows['SecuritySignals']],
        ];
    }
}
