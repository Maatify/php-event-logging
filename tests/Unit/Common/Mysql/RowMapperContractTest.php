<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\Common\Mysql;

use Closure;
use Maatify\EventLogging\AuditTrail\Infrastructure\Mysql\AuditTrailRowMapper;
use Maatify\EventLogging\AuthoritativeAudit\Infrastructure\Mysql\AuthoritativeAuditRowMapper;
use Maatify\EventLogging\BehaviorTrace\Infrastructure\Mysql\BehaviorTraceRowMapper;
use Maatify\EventLogging\BehaviorTrace\Recorder\BehaviorTraceDefaultPolicy;
use Maatify\EventLogging\Common\Mysql\RowReader;
use Maatify\EventLogging\DeliveryOperations\Infrastructure\Mysql\DeliveryOperationsRowMapper;
use Maatify\EventLogging\DiagnosticsTelemetry\Infrastructure\Mysql\DiagnosticsTelemetryRowMapper;
use Maatify\EventLogging\DiagnosticsTelemetry\Recorder\DiagnosticsTelemetryDefaultPolicy;
use Maatify\EventLogging\Exception\RowHydrationException;
use Maatify\EventLogging\SecuritySignals\Infrastructure\Mysql\SecuritySignalsRowMapper;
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

    public function testInvalidOptionalDateIsReported(): void
    {
        $this->expectException(RowHydrationException::class);
        $this->expectExceptionMessage('Column "scheduled_at" is missing or invalid.');

        [$map, $required] = self::mappers()['DeliveryOperations'];
        $map(['scheduled_at' => 'not a date'] + $required);
    }

    /** @return array<string, array{Closure(array<string, mixed>): object, array<string, int|string>}> */
    private static function mappers(): array
    {
        $common = ['id' => 1, 'event_id' => 'evt', 'occurred_at' => '2024-01-01 12:00:00.123456'];
        $rows = [
            'AuditTrail' => $common + ['actor_type' => 'USER', 'event_key' => 'view', 'entity_type' => 'doc'],
            'AuthoritativeAudit' => $common + ['actor_type' => 'USER', 'action' => 'update', 'target_type' => 'doc'],
            'BehaviorTrace' => $common + ['actor_type' => 'USER', 'action' => 'update'],
            'DeliveryOperations' => $common + ['channel' => 'email', 'operation_type' => 'send', 'status' => 'sent', 'attempt_no' => 0],
            'DiagnosticsTelemetry' => $common + ['actor_type' => 'USER', 'event_key' => 'boot', 'severity' => 'INFO'],
            'SecuritySignals' => $common + ['actor_type' => 'USER', 'signal_type' => 'login', 'severity' => 'INFO'],
        ];

        return [
            'AuditTrail' => [(new AuditTrailRowMapper())->map(...), $rows['AuditTrail']],
            'AuthoritativeAudit' => [(new AuthoritativeAuditRowMapper())->map(...), $rows['AuthoritativeAudit']],
            'BehaviorTrace' => [(new BehaviorTraceRowMapper(new BehaviorTraceDefaultPolicy()))->map(...), $rows['BehaviorTrace']],
            'DeliveryOperations' => [(new DeliveryOperationsRowMapper())->map(...), $rows['DeliveryOperations']],
            'DiagnosticsTelemetry' => [(new DiagnosticsTelemetryRowMapper(new DiagnosticsTelemetryDefaultPolicy()))->map(...), $rows['DiagnosticsTelemetry']],
            'SecuritySignals' => [(new SecuritySignalsRowMapper())->map(...), $rows['SecuritySignals']],
        ];
    }
}
