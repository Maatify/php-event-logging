<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Integration\Reading;

use DateTimeImmutable;
use Maatify\EventLogging\Tests\Integration\Support\MysqlTestDatabase;
use PDO;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/** Checks that every simple filter of both read paths selects the right events on real MySQL, in all six domains. */
#[CoversNothing]
final class ReadFilterTest extends TestCase
{
    /** Schema file, table to read and the required columns that no filter covers. */
    private const array DOMAINS = [
        'AuthoritativeAudit' => ['authoritative_audit', 'authoritative_audit_log', ['risk_level' => 'LOW', 'changes' => '{}']],
        'AuditTrail' => ['audit_trail', 'audit_trail', ['metadata' => '{}']],
        'SecuritySignals' => ['security_signals', 'security_signals', ['metadata' => '{}']],
        'BehaviorTrace' => ['behavior_trace', 'behavior_trace', ['metadata' => '{}']],
        'DiagnosticsTelemetry' => ['diagnostics_telemetry', 'diagnostics_telemetry', []],
        'DeliveryOperations' => ['delivery_operations', 'delivery_operations', ['metadata' => '{}']],
    ];

    /** Parameters that are not filters, and filters that have their own tests. */
    private const array SKIPPED = [
        'cursorOccurredAt', 'cursorId', 'limit', 'page', 'perPage', 'sortBy', 'sortDirection',
        'errorMessageLike', 'metadataFilters', 'nullStateFilters',
    ];

    /** Columns of the filters that are the two ends of a range. */
    private const array RANGES = [
        'after' => 'occurred_at', 'before' => 'occurred_at',
        'scheduledAfter' => 'scheduled_at', 'scheduledBefore' => 'scheduled_at',
        'completedAfter' => 'completed_at', 'completedBefore' => 'completed_at',
        'attemptNoMin' => 'attempt_no', 'attemptNoMax' => 'attempt_no',
    ];

    private const string NOON = '2024-01-01 12:00:00.000000';

    private ?PDO $pdo = null;

    protected function tearDown(): void
    {
        if ($this->pdo !== null) {
            MysqlTestDatabase::dropTables($this->pdo);
        }
        $this->pdo = null;
        parent::tearDown();
    }

    #[DataProvider('filters')]
    public function testAFilterReturnsOnlyTheMatchingEvent(string $domain, string $path, string $field): void
    {
        $column = self::RANGES[$field] ?? self::column($field);
        [$value, $matching, $other] = match (true) {
            str_ends_with($column, '_at') => [
                new DateTimeImmutable(self::NOON . '+00:00'),
                self::NOON,
                str_ends_with(strtolower($field), 'after') ? '2024-01-01 11:59:59.999999' : '2024-01-01 12:00:00.000001',
            ],
            $column === 'attempt_no' => [5, 5, $field === 'attemptNoMin' ? 4 : 6],
            $field === 'id' => [5, 5, 6],
            // Only the letter case tells two IDs of the host apart.
            self::isHostId($domain, $path, $field) => ['match', 'match', 'Match'],
            default => ['match', 'match', 'other'],
        };

        // Only the filtered column tells the two events apart, besides their identity.
        $this->insert($domain, ['id' => 5, 'event_id' => 'match', $column => $matching]);
        $this->insert($domain, ['id' => 6, 'event_id' => 'other', $column => $other]);

        // In some domains an ID filter needs the type filter of the same subject, which both events share.
        $type = substr($field, 0, -2) . 'Type';
        $filters = str_ends_with($field, 'Id') && in_array($type, self::parameters($domain, $path), true) ? [$type => 'same'] : [];

        $this->assertSame(['match'], $this->read($domain, $path, $filters + [$field => $value]));
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function filters(): iterable
    {
        foreach (array_keys(self::DOMAINS) as $domain) {
            foreach (['Query', 'AdminQuery'] as $path) {
                foreach (array_diff(self::parameters($domain, $path), self::SKIPPED) as $field) {
                    yield "$domain $path $field" => [$domain, $path, $field];
                }
            }
        }
    }

    #[DataProvider('domains')]
    public function testAnIntegerFindsOnlyItsOwnText(string $domain): void
    {
        $this->insert($domain, ['id' => 5, 'event_id' => 'match', 'actor_id' => '7']);
        $this->insert($domain, ['id' => 6, 'event_id' => 'other', 'actor_id' => '7a']);

        foreach (['Query', 'AdminQuery'] as $path) {
            $this->assertSame(['match'], $this->read($domain, $path, ['actorType' => 'same', 'actorId' => 7]), $path);
        }
    }

    /** A comparison that converts the column would still find the events, but read the whole table. */
    #[DataProvider('domains')]
    public function testTheIndexesServeTheTypeAndTheId(string $domain): void
    {
        $this->insert($domain, ['id' => 5, 'event_id' => 'match']);
        $this->assertNotNull($this->pdo);
        $table = 'maa_event_logging_' . self::DOMAINS[$domain][1];
        $indexes = $this->pdo->query("SHOW INDEX FROM $table WHERE Seq_in_index = 2 AND Column_name IN ('actor_id', 'entity_id', 'subject_id', 'target_id')");
        $this->assertNotFalse($indexes);
        $indexes = $indexes->fetchAll(PDO::FETCH_ASSOC);
        $this->assertNotEmpty($indexes);

        foreach ($indexes as $index) {
            $this->assertIsArray($index);
            ['Key_name' => $name, 'Column_name' => $column] = $index;
            $this->assertIsString($name);
            $this->assertIsString($column);
            $type = str_replace('_id', '_type', $column);
            $plan = $this->pdo->prepare("EXPLAIN SELECT * FROM $table FORCE INDEX ($name) WHERE $type = ? AND $column = ?");
            $plan->execute(['same', '0195f3b2-7c1e-7a40-8f00-1234567890ab']);
            $row = $plan->fetch(PDO::FETCH_ASSOC);
            $this->assertIsArray($row);
            $this->assertSame([$name, 'ref', 'const,const'], [$row['key'], $row['type'], $row['ref']]);
        }
    }

    #[DataProvider('domains')]
    public function testReadContinuesOldestFirstAfterItsCursor(string $domain): void
    {
        $this->insert($domain, ['id' => 5, 'event_id' => 'late', 'occurred_at' => '2024-01-01 13:00:00.000000']);
        $this->insert($domain, ['id' => 6, 'event_id' => 'first at noon', 'occurred_at' => self::NOON]);
        $this->insert($domain, ['id' => 7, 'event_id' => 'second at noon', 'occurred_at' => self::NOON]);
        $repository = self::reflect("$domain\\Repository\\Mysql\\{$domain}QueryMysqlRepository")->newInstance($this->pdo);
        $this->assertTrue(method_exists($repository, 'read'));

        $read = [];
        $cursor = null;
        do {
            $events = $repository->read($cursor, 1);
            $this->assertIsIterable($events);
            $events = iterator_to_array($events, false);
            $this->assertLessThanOrEqual(1, count($events));
            foreach ($events as $event) {
                $this->assertInstanceOf(self::reflect("$domain\\DTO\\{$domain}ViewDTO")->getName(), $event);
                $values = get_object_vars($event);
                $read[] = $values['eventId'];
                $cursor = self::reflect("$domain\\Criteria\\{$domain}CursorDTO")->newInstance($values['occurredAt'], $values['id']);
            }
        } while ($events !== [] && count($read) < 4);

        $this->assertSame(['first at noon', 'second at noon', 'late'], $read);
    }

    #[DataProvider('domains')]
    public function testAnAdminPageFollowsTheRequestedDirection(string $domain): void
    {
        $this->insert($domain, ['id' => 5, 'event_id' => 'late', 'occurred_at' => '2024-01-01 13:00:00.000000']);
        $this->insert($domain, ['id' => 6, 'event_id' => 'early', 'occurred_at' => self::NOON]);

        $this->assertSame(['early', 'late'], $this->read($domain, 'AdminQuery', ['sortDirection' => 'ASC']));
        $this->assertSame(['late', 'early'], $this->read($domain, 'AdminQuery', ['sortDirection' => 'DESC']));
    }

    /** @return iterable<string, array{string}> */
    public static function domains(): iterable
    {
        foreach (array_keys(self::DOMAINS) as $domain) {
            yield $domain => [$domain];
        }
    }

    /**
     * @param array<string, mixed> $criteria
     * @return list<string> The event IDs that the read returns, in its order.
     */
    private function read(string $domain, string $path, array $criteria): array
    {
        $repository = self::reflect("$domain\\Repository\\Mysql\\{$domain}{$path}MysqlRepository")->newInstance($this->pdo);
        $request = self::reflect(self::criteria($domain, $path))->newInstanceArgs($criteria);

        if ($path === 'Query') {
            $this->assertTrue(method_exists($repository, 'find'));
            $events = $repository->find($request);
        } else {
            $this->assertTrue(method_exists($repository, 'paginate'));
            $page = $repository->paginate($request);
            $this->assertIsObject($page);
            $values = get_object_vars($page);
            $events = $values['items'];
            $this->assertIsArray($events);
            $this->assertSame(2, $values['total']);
            $this->assertSame(count($events), $values['filtered']);
        }

        $this->assertIsArray($events);
        $ids = [];
        foreach ($events as $event) {
            $this->assertIsObject($event);
            $id = get_object_vars($event)['eventId'];
            $this->assertIsString($id);
            $ids[] = $id;
        }

        return $ids;
    }

    /** @param array<string, int|string> $values */
    private function insert(string $domain, array $values): void
    {
        [$schema, $table, $row] = self::DOMAINS[$domain];

        if ($this->pdo === null) {
            $this->pdo = MysqlTestDatabase::connect();
            $this->pdo->exec((string) file_get_contents(dirname(__DIR__, 3) . "/schema/schema.maa_event_logging_$schema.sql"));
            // The several statements of a schema file leave results open on their connection.
            $this->pdo = MysqlTestDatabase::connect();
        }

        foreach (array_diff(self::parameters($domain, 'AdminQuery'), self::SKIPPED, array_keys(self::RANGES)) as $field) {
            $row[self::column($field)] = self::type($domain, 'AdminQuery', $field) === '?int' ? 1 : 'same';
        }
        $row = $values + $row + ['occurred_at' => self::NOON];

        $columns = array_keys($row);
        $this->pdo->prepare(sprintf('INSERT INTO maa_event_logging_%s (%s) VALUES (:%s)', $table, implode(', ', $columns), implode(', :', $columns)))
            ->execute($row);
    }

    /** @return list<string> */
    private static function parameters(string $domain, string $path): array
    {
        return array_keys(self::types($domain, $path));
    }

    private static function isHostId(string $domain, string $path, string $field): bool
    {
        return str_ends_with($field, 'Id') && self::type($domain, $path, $field) === 'string|int|null';
    }

    private static function type(string $domain, string $path, string $field): string
    {
        return self::types($domain, $path)[$field];
    }

    /** @return array<string, string> The type of each constructor parameter. */
    private static function types(string $domain, string $path): array
    {
        $types = [];
        foreach (self::reflect(self::criteria($domain, $path))->getConstructor()?->getParameters() ?? [] as $parameter) {
            $types[$parameter->getName()] = (string) $parameter->getType();
        }

        return $types;
    }

    private static function criteria(string $domain, string $path): string
    {
        return "$domain\\Criteria\\{$domain}" . ($path === 'Query' ? 'QueryDTO' : 'AdminQueryRequestDTO');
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
}
