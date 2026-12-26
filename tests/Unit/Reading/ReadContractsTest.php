<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\Reading;

use DateTimeImmutable;
use JsonSerializable;
use Maatify\EventLogging\AuditTrail\Mapper\AuditTrailRowMapper;
use Maatify\EventLogging\AuthoritativeAudit\Mapper\AuthoritativeAuditRowMapper;
use Maatify\EventLogging\BehaviorTrace\Mapper\BehaviorTraceRowMapper;
use Maatify\EventLogging\Exception\EventLoggingExceptionInterface;
use Maatify\EventLogging\Exception\RowHydrationException;
use Maatify\EventLogging\Tests\Support\FakePdo;
use Maatify\PhpPersistence\Pagination\Criteria\PdoPaginationQueryDescriptor;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PDO;
use PDOStatement;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;
use Throwable;

/** Checks the rules that the read types of all six domains share. */
#[CoversNothing]
final class ReadContractsTest extends TestCase
{
    /** Table and prefix of the read type names of each domain. */
    private const array DOMAINS = [
        'AuthoritativeAudit' => 'authoritative_audit',
        'AuditTrail' => 'audit_trail',
        'SecuritySignals' => 'security_signals',
        'BehaviorTrace' => 'behavior_trace',
        'DiagnosticsTelemetry' => 'diagnostics_telemetry',
        'DeliveryOperations' => 'delivery_operations',
    ];

    #[DataProvider('dataObjects')]
    public function testEveryValueIsKeptAndSerializedUnderItsName(string $class): void
    {
        $values = [];
        foreach (self::parameters($class) as $position => $parameter) {
            $values[$parameter->getName()] = self::valueFor($parameter, $position + 1);
        }

        $object = self::create($class, $values);
        foreach (self::parameters($class) as $parameter) {
            if (self::isHostId($parameter)) {
                $id = $values[$parameter->getName()];
                $this->assertIsInt($id);
                $values[$parameter->getName()] = (string) $id;
            }
        }

        $kept = get_object_vars($object);
        $this->assertSame($values, array_replace($values, $kept));
        $this->assertCount(count($values), $kept);
        $this->assertInstanceOf(JsonSerializable::class, $object);
        $this->assertSame(
            array_map(static fn(mixed $value): mixed => $value instanceof DateTimeImmutable ? $value->format('Y-m-d\TH:i:s.uP') : $value, $values),
            $object->jsonSerialize(),
        );
    }

    /** @return iterable<string, array{string}> */
    public static function dataObjects(): iterable
    {
        foreach (array_keys(self::DOMAINS) as $domain) {
            foreach (["Criteria\\{$domain}QueryDTO", "Criteria\\{$domain}AdminQueryRequestDTO", "Criteria\\{$domain}CursorDTO", "DTO\\{$domain}AdminPageResultDTO", "DTO\\{$domain}ViewDTO"] as $class) {
                yield "$domain\\$class" => ["$domain\\$class"];
            }
        }
    }

    #[DataProvider('domains')]
    public function testEveryColumnIsReadIntoItsOwnField(string $domain): void
    {
        $row = [];
        $expected = [];
        foreach (self::parameters("$domain\\DTO\\{$domain}ViewDTO") as $position => $parameter) {
            $value = self::valueFor($parameter, $position + 1);
            if ($value instanceof DateTimeImmutable) {
                $value = $value->format('Y-m-d H:i:s.u');
            }
            $expected[$parameter->getName()] = $value;
            $row[self::column($parameter->getName())] = is_array($value) ? json_encode($value, JSON_THROW_ON_ERROR) : $value;
        }

        $mapper = self::create("$domain\\Mapper\\{$domain}RowMapper", []);
        $this->assertTrue(method_exists($mapper, 'map'));
        $event = $mapper->map($row);

        $this->assertIsObject($event);
        $this->assertSame($expected, array_map(
            static fn(mixed $value): mixed => $value instanceof DateTimeImmutable ? $value->format('Y-m-d H:i:s.u') : $value,
            get_object_vars($event),
        ));
    }

    /** @return iterable<string, array{string}> */
    public static function domains(): iterable
    {
        foreach (array_keys(self::DOMAINS) as $domain) {
            yield $domain => [$domain];
        }
    }

    #[DataProvider('cursorReads')]
    public function testACursorReadHasNoUpperLimit(string $domain, string $method): void
    {
        $pdo = new FakePdo();
        $repository = self::create("$domain\\Repository\\Mysql\\{$domain}QueryMysqlRepository", ['pdo' => $pdo]);

        if ($method === 'find') {
            $this->assertTrue(method_exists($repository, 'find'));
            $repository->find(self::create("$domain\\Criteria\\{$domain}QueryDTO", ['limit' => 100_000]));
        } else {
            $this->assertTrue(method_exists($repository, 'read'));
            $events = $repository->read(null, 100_000);
            $this->assertIsIterable($events);
            foreach ($events as $event) {
                $this->fail('There is no event.');
            }
        }

        $this->assertStringEndsWith(' LIMIT 100000', $pdo->lastStatement->queryString ?? '');
    }

    /** @return iterable<string, array{string, string}> */
    public static function cursorReads(): iterable
    {
        foreach (array_keys(self::DOMAINS) as $domain) {
            yield "$domain find" => [$domain, 'find'];
            yield "$domain read" => [$domain, 'read'];
        }
    }

    #[DataProvider('domains')]
    public function testFindRaisesALimitBelowOneToOne(string $domain): void
    {
        foreach ([0, -5] as $limit) {
            $pdo = new FakePdo();
            $repository = self::create("$domain\\Repository\\Mysql\\{$domain}QueryMysqlRepository", ['pdo' => $pdo]);
            $this->assertTrue(method_exists($repository, 'find'));

            $repository->find(self::create("$domain\\Criteria\\{$domain}QueryDTO", ['limit' => $limit]));

            $this->assertStringEndsWith(' LIMIT 1', $pdo->lastStatement->queryString ?? '');
        }
    }

    #[DataProvider('domains')]
    public function testReadContinuesAfterItsCursorAndQueriesOnlyWhenItIsIterated(string $domain): void
    {
        $table = 'maa_event_logging_' . self::DOMAINS[$domain];
        $cursor = self::create("$domain\\Criteria\\{$domain}CursorDTO", [
            'lastOccurredAt' => new DateTimeImmutable('2024-06-01T02:30:00.123456+03:00'),
            'lastId' => 7,
        ]);

        foreach ([0, -5] as $limit) {
            $pdo = new FakePdo();
            $events = self::events($domain, $pdo, $cursor, $limit);
            $this->assertNull($pdo->lastStatement, 'The query ran before the first event was requested.');

            $this->assertSame([], iterator_to_array($events, false));
            $this->assertNotNull($pdo->lastStatement);
            $this->assertSame(
                match ($domain) {
                    'AuthoritativeAudit' => AuthoritativeAuditRowMapper::SELECT . ' WHERE 1=1 AND',
                    'AuditTrail' => 'SELECT ' . AuditTrailRowMapper::COLUMNS . " FROM $table WHERE",
                    'BehaviorTrace' => 'SELECT ' . BehaviorTraceRowMapper::COLUMNS . " FROM $table WHERE",
                    default => "SELECT * FROM $table WHERE 1=1 AND",
                }
                . ' (occurred_at > :last_occurred_at OR (occurred_at = :last_occurred_at_eq AND id > :last_id))'
                . ' ORDER BY occurred_at ASC, id ASC LIMIT 1',
                $pdo->lastStatement->queryString,
            );
            $this->assertSame([
                ':last_occurred_at' => '2024-05-31 23:30:00.123456',
                ':last_occurred_at_eq' => '2024-05-31 23:30:00.123456',
                ':last_id' => 7,
            ], $pdo->lastStatement->executedParams);
        }
    }

    #[DataProvider('domains')]
    public function testReadReportsAnInvalidRowAsAStorageFailure(string $domain): void
    {
        $statement = $this->createStub(PDOStatement::class);
        $statement->method('execute')->willReturn(true);
        $statement->method('errorCode')->willReturn('00000');
        $statement->method('fetch')->willReturn(['id' => 'invalid'], false);
        $pdo = $this->createStub(PDO::class);
        $pdo->method('prepare')->willReturn($statement);

        $caught = null;
        try {
            iterator_to_array(self::events($domain, $pdo, null, 100), false);
        } catch (Throwable $caught) {
        }

        $this->assertNotNull($caught);
        $this->assertSame("Maatify\\EventLogging\\$domain\\Exception\\{$domain}StorageException", $caught::class);
        $this->assertInstanceOf(RowHydrationException::class, $caught->getPrevious());
    }

    #[DataProvider('textLimits')]
    public function testAdminTextIsLimitedToItsColumn(string $domain, string $field, int $limit): void
    {
        $class = "$domain\\Criteria\\{$domain}AdminQueryRequestDTO";
        $text = str_repeat('ع', $limit);

        $accepted = get_object_vars(self::create($class, [$field => " $text "]));
        $this->assertSame(str_starts_with($field, 'sort') ? null : $text, $accepted[$field]);

        $this->assertRejected($class, [$field => $text . 'ع'], $field);
        $this->assertRejected($class, [$field => "\xB1"], $field);
    }

    /** @return iterable<string, array{string, string, int}> */
    public static function textLimits(): iterable
    {
        foreach (self::DOMAINS as $domain => $table) {
            $schema = (string) file_get_contents(dirname(__DIR__, 3) . "/schema/schema.maa_event_logging_$table.sql");
            foreach (self::parameters("$domain\\Criteria\\{$domain}AdminQueryRequestDTO") as $parameter) {
                $field = $parameter->getName();
                if ((string) $parameter->getType() !== '?string') {
                    continue;
                }
                $limit = ['sortBy' => 64, 'sortDirection' => 4, 'errorMessageLike' => 128][$field] ?? null;
                if ($limit === null) {
                    self::assertSame(1, preg_match('/^\s+' . self::column($field) . ' (?:VAR)?CHAR\((\d+)\)/m', $schema, $column), "$domain $field");
                    $limit = (int) $column[1];
                }
                yield "$domain $field" => [$domain, $field, $limit];
            }
        }
    }

    #[DataProvider('domains')]
    public function testAnAdminIdMustBeValid(string $domain): void
    {
        $class = "$domain\\Criteria\\{$domain}AdminQueryRequestDTO";
        $fields = 0;
        foreach (self::parameters($class) as $parameter) {
            $field = $parameter->getName();
            if (! self::isHostId($parameter)) {
                continue;
            }
            ++$fields;
            $type = [substr($field, 0, -2) . 'Type' => 'type'];

            foreach ([[1, '1'], [' 7Bc-~ ', '7Bc-~'], [str_repeat('x', 64), str_repeat('x', 64)], [' ', null]] as [$given, $expected]) {
                $this->assertSame($expected, get_object_vars(self::create($class, $type + [$field => $given]))[$field]);
            }
            foreach ([0, -1, 'a b', "a\0b", 'é', "\xB1", str_repeat('x', 65)] as $invalid) {
                $this->assertRejected($class, $type + [$field => $invalid], $field);
            }
        }
        $this->assertGreaterThan(0, $fields);
    }

    #[DataProvider('domains')]
    public function testACursorQueryRejectsAnInvalidId(string $domain): void
    {
        $class = "$domain\\Criteria\\{$domain}QueryDTO";
        foreach (array_filter(self::parameters($class), self::isHostId(...)) as $parameter) {
            // MySQL ignores spaces at the end, so such a value would find another ID.
            foreach ([0, '', 'abc ', "\xB1", str_repeat('x', 65)] as $invalid) {
                $this->assertRejected($class, [$parameter->getName() => $invalid], $parameter->getName());
            }
        }
    }

    public function testDeliveryOperationsLimitsAreInclusive(): void
    {
        $class = 'DeliveryOperations\Criteria\DeliveryOperationsAdminQueryRequestDTO';
        $this->assertSame(1, get_object_vars(self::create($class, ['id' => 1]))['id']);
        $this->assertRejected($class, ['id' => 0], 'id');
        $five = ['$.a' => 1, '$.b' => 2, '$.c' => 3, '$.d' => 4, '$.a.b.c.d.e' => 5];
        $longest = '$.' . str_repeat('a', 62);

        foreach ([['metadataFilters' => $five], ['metadataFilters' => [$longest => 1]], ['attemptNoMin' => 0, 'attemptNoMax' => 0]] as $values) {
            $this->assertSame($values, array_intersect_key(get_object_vars(self::create($class, $values)), $values));
        }

        $this->assertRejected($class, ['metadataFilters' => $five + ['$.f' => 6]], 'count');
        $this->assertRejected($class, ['metadataFilters' => ['$.a.b.c.d.e.f' => 1]], 'path');
        $this->assertRejected($class, ['metadataFilters' => [$longest . 'a' => 1]], 'path');
        $this->assertRejected($class, ['attemptNoMin' => -1], 'attemptNoMin');
        $this->assertRejected($class, ['attemptNoMax' => -1], 'attemptNoMax');
        $this->assertRejected($class, ['attemptNoMin' => 2, 'attemptNoMax' => 1], 'range');
    }

    /** @param array<string, mixed> $others */
    #[DataProvider('dateFields')]
    public function testADateMustFitTheStorageInUtc(string $class, string $field, array $others): void
    {
        foreach (['9999-12-31T23:59:59.999999+00:00', '0000-01-01T00:00:00.000000+00:00', '0000-01-01T02:00:00.000000+02:00'] as $date) {
            $date = new DateTimeImmutable($date);
            $this->assertSame($date, get_object_vars(self::create($class, $others + [$field => $date]))[$field]);
        }
        foreach (['9999-12-31T23:59:59-05:00', '0000-01-01T01:59:59+02:00'] as $date) {
            $this->assertRejected($class, $others + [$field => new DateTimeImmutable($date)], $field);
        }
    }

    #[DataProvider('adminDateFields')]
    public function testAnAdminDateIsComparedInUtc(string $domain, string $class, string $field): void
    {
        $builder = self::create("$domain\\Builder\\{$domain}AdminQueryDescriptorBuilder", []);
        $this->assertTrue(method_exists($builder, 'build'));
        $descriptor = $builder->build(self::create($class, [$field => new DateTimeImmutable('2024-06-01T02:30:00.123456+03:00')]));

        $this->assertInstanceOf(PdoPaginationQueryDescriptor::class, $descriptor);
        $this->assertSame([self::column($field) => '2024-05-31 23:30:00.123456'], $descriptor->dataParams);
        $this->assertSame($descriptor->dataParams, $descriptor->filteredCountParams);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function adminDateFields(): iterable
    {
        foreach (self::dateFields() as $name => [$class, $field]) {
            if (str_contains($class, 'AdminQuery')) {
                yield $name => [explode('\\', $class)[0], $class, $field];
            }
        }
    }

    /** @return iterable<string, array{string, string, array<string, mixed>}> */
    public static function dateFields(): iterable
    {
        foreach (self::dataObjects() as [$class]) {
            if (!str_contains($class, '\Criteria\\')) {
                continue;
            }
            foreach (self::parameters($class) as $parameter) {
                if (str_contains((string) $parameter->getType(), 'DateTimeImmutable')) {
                    $others = ['cursorOccurredAt' => ['cursorId' => 1], 'lastOccurredAt' => ['lastId' => 1]];
                    yield "$class {$parameter->getName()}" => [$class, $parameter->getName(), $others[$parameter->getName()] ?? []];
                }
            }
        }
    }

    /** @param array<string, mixed> $values */
    private function assertRejected(string $class, array $values, string $message): void
    {
        try {
            self::create($class, $values);
        } catch (EventLoggingExceptionInterface $exception) {
            $this->assertStringContainsString($message, $exception->getMessage());

            return;
        }

        $this->fail("$class accepted an invalid $message.");
    }

    /** @param array<string, mixed> $values */
    private static function create(string $class, array $values): object
    {
        return self::reflect($class)->newInstanceArgs($values);
    }

    /** @return list<ReflectionParameter> */
    private static function parameters(string $class): array
    {
        return self::reflect($class)->getConstructor()?->getParameters() ?? [];
    }

    /** @return ReflectionClass<object> */
    private static function reflect(string $class): ReflectionClass
    {
        $class = "Maatify\\EventLogging\\$class";
        self::assertTrue(class_exists($class));

        return new ReflectionClass($class);
    }

    private static function column(string $field): string
    {
        return strtolower((string) preg_replace('/[A-Z]/', '_$0', $field));
    }

    /** Returns a value that no other field of the same object has, apart from boolean fields. */
    private static function valueFor(ReflectionParameter $parameter, int $position): mixed
    {
        $fixed = ['sortBy' => 'occurred_at', 'sortDirection' => 'ASC', 'metadataFilters' => ['$.a' => $position], 'nullStateFilters' => ['actorId' => true]];
        if (isset($fixed[$parameter->getName()])) {
            return $fixed[$parameter->getName()];
        }

        $type = $parameter->getType();

        return match ($type instanceof ReflectionNamedType ? $type->getName() : 'int') {
            'string' => "text$position",
            'array' => ['n' => $position],
            'bool' => $parameter->getName() === 'hasNext',
            DateTimeImmutable::class => new DateTimeImmutable(sprintf('2024-01-01T10:00:%02d.123456+02:00', $position)),
            default => $position,
        };
    }

    /** @return iterable<mixed> */
    private static function events(string $domain, PDO $pdo, ?object $cursor, int $limit): iterable
    {
        $repository = self::create("$domain\\Repository\\Mysql\\{$domain}QueryMysqlRepository", ['pdo' => $pdo]);
        self::assertTrue(method_exists($repository, 'read'));
        $events = $repository->read($cursor, $limit);
        self::assertIsIterable($events);

        return $events;
    }

    /** Page numbers also accept both types, but only an ID of the host becomes text. */
    private static function isHostId(ReflectionParameter $parameter): bool
    {
        return str_ends_with($parameter->getName(), 'Id') && (string) $parameter->getType() === 'string|int|null';
    }
}
