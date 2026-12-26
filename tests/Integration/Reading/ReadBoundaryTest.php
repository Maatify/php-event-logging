<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Integration\Reading;

use Closure;
use DateTimeImmutable;
use Maatify\EventLogging\AuditTrail\Criteria\AuditTrailAdminQueryRequestDTO;
use Maatify\EventLogging\AuditTrail\Criteria\AuditTrailQueryDTO;
use Maatify\EventLogging\AuditTrail\Exception\AuditTrailStorageException;
use Maatify\EventLogging\AuditTrail\Repository\Mysql\AuditTrailAdminQueryMysqlRepository;
use Maatify\EventLogging\AuditTrail\Repository\Mysql\AuditTrailQueryMysqlRepository;
use Maatify\EventLogging\AuthoritativeAudit\Criteria\AuthoritativeAuditAdminQueryRequestDTO;
use Maatify\EventLogging\AuthoritativeAudit\Criteria\AuthoritativeAuditQueryDTO;
use Maatify\EventLogging\AuthoritativeAudit\Exception\AuthoritativeAuditStorageException;
use Maatify\EventLogging\AuthoritativeAudit\Repository\Mysql\AuthoritativeAuditAdminQueryMysqlRepository;
use Maatify\EventLogging\AuthoritativeAudit\Repository\Mysql\AuthoritativeAuditOutboxWriterMysqlRepository;
use Maatify\EventLogging\AuthoritativeAudit\Repository\Mysql\AuthoritativeAuditQueryMysqlRepository;
use Maatify\EventLogging\AuthoritativeAudit\Service\AuthoritativeAuditRecorder;
use Maatify\EventLogging\BehaviorTrace\Criteria\BehaviorTraceAdminQueryRequestDTO;
use Maatify\EventLogging\BehaviorTrace\Criteria\BehaviorTraceCursorDTO;
use Maatify\EventLogging\BehaviorTrace\Criteria\BehaviorTraceQueryDTO;
use Maatify\EventLogging\BehaviorTrace\DTO\BehaviorTraceViewDTO;
use Maatify\EventLogging\BehaviorTrace\Enum\BehaviorTraceActorTypeInterface;
use Maatify\EventLogging\BehaviorTrace\Exception\BehaviorTraceStorageException;
use Maatify\EventLogging\BehaviorTrace\Factory\BehaviorTraceFactory;
use Maatify\EventLogging\BehaviorTrace\Repository\Mysql\BehaviorTraceAdminQueryMysqlRepository;
use Maatify\EventLogging\BehaviorTrace\Repository\Mysql\BehaviorTraceQueryMysqlRepository;
use Maatify\EventLogging\BehaviorTrace\Service\BehaviorTraceDefaultPolicy;
use Maatify\EventLogging\DeliveryOperations\Criteria\DeliveryOperationsAdminQueryRequestDTO;
use Maatify\EventLogging\DeliveryOperations\Criteria\DeliveryOperationsQueryDTO;
use Maatify\EventLogging\DeliveryOperations\Exception\DeliveryOperationsStorageException;
use Maatify\EventLogging\DeliveryOperations\Repository\Mysql\DeliveryOperationsAdminQueryMysqlRepository;
use Maatify\EventLogging\DeliveryOperations\Repository\Mysql\DeliveryOperationsQueryMysqlRepository;
use Maatify\EventLogging\DiagnosticsTelemetry\Criteria\DiagnosticsTelemetryAdminQueryRequestDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\Criteria\DiagnosticsTelemetryQueryDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\DTO\DiagnosticsTelemetryViewDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\Enum\DiagnosticsTelemetryActorTypeInterface;
use Maatify\EventLogging\DiagnosticsTelemetry\Enum\DiagnosticsTelemetrySeverityInterface;
use Maatify\EventLogging\DiagnosticsTelemetry\Exception\DiagnosticsTelemetryStorageException;
use Maatify\EventLogging\DiagnosticsTelemetry\Factory\DiagnosticsTelemetryFactory;
use Maatify\EventLogging\DiagnosticsTelemetry\Repository\Mysql\DiagnosticsTelemetryAdminQueryMysqlRepository;
use Maatify\EventLogging\DiagnosticsTelemetry\Repository\Mysql\DiagnosticsTelemetryQueryMysqlRepository;
use Maatify\EventLogging\DiagnosticsTelemetry\Service\DiagnosticsTelemetryDefaultPolicy;
use Maatify\EventLogging\DiagnosticsTelemetry\Service\DiagnosticsTelemetryPolicyInterface;
use Maatify\EventLogging\Exception\RowHydrationException;
use Maatify\EventLogging\Factory\EventLoggingProviderFactory;
use Maatify\EventLogging\SecuritySignals\Criteria\SecuritySignalsAdminQueryRequestDTO;
use Maatify\EventLogging\SecuritySignals\Criteria\SecuritySignalsQueryDTO;
use Maatify\EventLogging\SecuritySignals\Exception\SecuritySignalsStorageException;
use Maatify\EventLogging\SecuritySignals\Repository\Mysql\SecuritySignalsAdminQueryMysqlRepository;
use Maatify\EventLogging\SecuritySignals\Repository\Mysql\SecuritySignalsQueryMysqlRepository;
use Maatify\EventLogging\Tests\Integration\Support\MysqlIntegrationTestCase;
use Maatify\EventLogging\Tests\Integration\Support\MysqlTestDatabase;
use Maatify\EventLogging\Tests\Support\FixedClock;
use Maatify\EventLogging\Tests\Support\SpyLogger;
use PDO;
use Pdo\Mysql;
use PDOException;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Throwable;

/** Checks which failures a read translates and which it leaves alone, against real MySQL. */
#[CoversNothing]
final class ReadBoundaryTest extends MysqlIntegrationTestCase
{
    private const array SCHEMAS = [
        'schema/schema.maa_event_logging_audit_trail.sql',
        'schema/schema.maa_event_logging_authoritative_audit.sql',
        'schema/schema.maa_event_logging_behavior_trace.sql',
        'schema/schema.maa_event_logging_delivery_operations.sql',
        'schema/schema.maa_event_logging_diagnostics_telemetry.sql',
        'schema/schema.maa_event_logging_security_signals.sql',
    ];

    /** Table, required columns and their values. */
    private const array ROWS = [
        'AuditTrail' => ['maa_event_logging_audit_trail', 'actor_type, event_key, entity_type, metadata', "'USER', 'view', 'doc', '{}'"],
        'AuthoritativeAudit' => ['maa_event_logging_authoritative_audit_log', 'actor_type, action, target_type, risk_level, changes', "'USER', 'update', 'doc', 'LOW', '{}'"],
        'BehaviorTrace' => ['maa_event_logging_behavior_trace', 'actor_type, action, metadata', "'USER', 'update', '{}'"],
        'DeliveryOperations' => ['maa_event_logging_delivery_operations', 'channel, operation_type, status, metadata', "'email', 'send', 'sent', '{}'"],
        'DiagnosticsTelemetry' => ['maa_event_logging_diagnostics_telemetry', 'actor_type, event_key, severity', "'USER', 'boot', 'INFO'"],
        'SecuritySignals' => ['maa_event_logging_security_signals', 'actor_type, signal_type, severity, metadata', "'USER', 'login', 'INFO', '{}'"],
    ];

    protected function getDomainSchemaFile(): string
    {
        return self::SCHEMAS[0];
    }

    /** @return list<string> */
    protected function getDomainSchemaFiles(): array
    {
        return self::SCHEMAS;
    }

    /** @return array<int, string> */
    protected function getTableNames(): array
    {
        return [...array_column(self::ROWS, 0), 'maa_event_logging_authoritative_audit_outbox', 'maa_event_logging_authoritative_audit_pending'];
    }

    /**
     * @param Closure(PDO): iterable<object> $find
     * @param Closure(PDO): object $paginate
     * @param class-string<Throwable> $storageException
     */
    #[DataProvider('domains')]
    public function testAnIdAbovePhpIntMaxIsAStorageFailure(string $domain, Closure $find, Closure $paginate, string $storageException): void
    {
        $this->insertRows($domain, '9223372036854775808');

        foreach (['find' => $find, 'paginate' => $paginate] as $path => $read) {
            $exception = $this->failureOf(fn() => $read($this->connection()));
            $this->assertInstanceOf($storageException, $exception, $path);
            $this->assertInstanceOf(RowHydrationException::class, $exception->getPrevious(), $path);
            $this->assertStringContainsString('Column "id"', $exception->getMessage(), $path);
        }
    }

    /**
     * @param Closure(PDO): iterable<object> $find
     * @param Closure(PDO): object $paginate
     */
    #[DataProvider('domains')]
    public function testTheLargestRepresentableIdIsRead(string $domain, Closure $find, Closure $paginate): void
    {
        $this->insertRows($domain, (string) PHP_INT_MAX);

        foreach ($find($this->connection()) as $event) {
            $this->assertSame(PHP_INT_MAX, get_object_vars($event)['id']);
        }
        $this->assertSame(1, get_object_vars($paginate($this->connection()))['filtered']);
    }

    public function testEveryReaderReturnsTheStoredEventsOfItsDomain(): void
    {
        $readers = EventLoggingProviderFactory::createReader($this->connection());
        $results = [
            'AuthoritativeAudit' => static fn(): array => [
                $readers->authoritativeAudit()->paginate(new AuthoritativeAuditAdminQueryRequestDTO())->items,
                $readers->authoritativeAudit()->find(new AuthoritativeAuditQueryDTO()),
                $readers->authoritativeAudit()->read(),
            ],
            'AuditTrail' => static fn(): array => [
                $readers->auditTrail()->paginate(new AuditTrailAdminQueryRequestDTO())->items,
                $readers->auditTrail()->find(new AuditTrailQueryDTO()),
                $readers->auditTrail()->read(),
            ],
            'SecuritySignals' => static fn(): array => [
                $readers->securitySignals()->paginate(new SecuritySignalsAdminQueryRequestDTO())->items,
                $readers->securitySignals()->find(new SecuritySignalsQueryDTO()),
                $readers->securitySignals()->read(),
            ],
            'BehaviorTrace' => static fn(): array => [
                $readers->behaviorTrace()->paginate(new BehaviorTraceAdminQueryRequestDTO())->items,
                $readers->behaviorTrace()->find(new BehaviorTraceQueryDTO()),
                $readers->behaviorTrace()->read(),
            ],
            'DiagnosticsTelemetry' => static fn(): array => [
                $readers->diagnosticsTelemetry()->paginate(new DiagnosticsTelemetryAdminQueryRequestDTO())->items,
                $readers->diagnosticsTelemetry()->find(new DiagnosticsTelemetryQueryDTO()),
                $readers->diagnosticsTelemetry()->read(),
            ],
            'DeliveryOperations' => static fn(): array => [
                $readers->deliveryOperations()->paginate(new DeliveryOperationsAdminQueryRequestDTO())->items,
                $readers->deliveryOperations()->find(new DeliveryOperationsQueryDTO()),
                $readers->deliveryOperations()->read(),
            ],
        ];

        // Each domain has its own IDs, so an event of another domain cannot pass for one of these.
        $expected = [];
        foreach (array_keys($results) as $position => $domain) {
            $older = 10 * $position + 1;
            $this->insertRows($domain, (string) $older, (string) ($older + 1));
            $expected[$domain] = [[$older + 1, $older], [$older + 1, $older], [$older, $older + 1]];
        }

        foreach ($results as $domain => $read) {
            $ids = [];
            foreach ($read() as $events) {
                $found = [];
                foreach ($events as $event) {
                    $found[] = $event->id;
                }
                $ids[] = $found;
            }
            $this->assertSame($expected[$domain], $ids, $domain);
        }
    }

    /** @param Closure(PDO, int|null): object $paginate */
    #[DataProvider('adminPages')]
    public function testAnAdminPageHasTheDocumentedSizeAndOrder(Closure $paginate): void
    {
        foreach ([[null, 20], [1, 1], [0, 1], [200, 200], [201, 200]] as [$perPage, $expected]) {
            $page = get_object_vars($paginate($this->connection(), $perPage));
            $this->assertSame([1, $expected, 'occurred_at', 'DESC'], [$page['page'], $page['perPage'], $page['sortBy'], $page['sortDirection']]);
        }
    }

    /** @return iterable<string, array{Closure(PDO, int|null): object}> */
    public static function adminPages(): iterable
    {
        yield 'AuditTrail' => [static fn(PDO $pdo, ?int $perPage): object => (new AuditTrailAdminQueryMysqlRepository($pdo))->paginate(new AuditTrailAdminQueryRequestDTO(perPage: $perPage))];
        yield 'AuthoritativeAudit' => [static fn(PDO $pdo, ?int $perPage): object => (new AuthoritativeAuditAdminQueryMysqlRepository($pdo))->paginate(new AuthoritativeAuditAdminQueryRequestDTO(perPage: $perPage))];
        yield 'BehaviorTrace' => [static fn(PDO $pdo, ?int $perPage): object => (new BehaviorTraceAdminQueryMysqlRepository($pdo))->paginate(new BehaviorTraceAdminQueryRequestDTO(perPage: $perPage))];
        yield 'DeliveryOperations' => [static fn(PDO $pdo, ?int $perPage): object => (new DeliveryOperationsAdminQueryMysqlRepository($pdo))->paginate(new DeliveryOperationsAdminQueryRequestDTO(perPage: $perPage))];
        yield 'DiagnosticsTelemetry' => [static fn(PDO $pdo, ?int $perPage): object => (new DiagnosticsTelemetryAdminQueryMysqlRepository($pdo))->paginate(new DiagnosticsTelemetryAdminQueryRequestDTO(perPage: $perPage))];
        yield 'SecuritySignals' => [static fn(PDO $pdo, ?int $perPage): object => (new SecuritySignalsAdminQueryMysqlRepository($pdo))->paginate(new SecuritySignalsAdminQueryRequestDTO(perPage: $perPage))];
    }

    public function testTheOutermostDatesThatAQueryAcceptsFindEveryEvent(): void
    {
        $this->insertRows('BehaviorTrace', '1');
        $first = new DateTimeImmutable('0000-01-01T00:00:00Z');
        $last = new DateTimeImmutable('9999-12-31T23:59:59.999999Z');

        foreach ([true, false] as $emulated) {
            $pdo = $this->connection();
            $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, $emulated);
            $cursorReads = new BehaviorTraceQueryMysqlRepository($pdo);

            $this->assertCount(1, $cursorReads->find(new BehaviorTraceQueryDTO(after: $first, before: $last)));
            $this->assertCount(1, $cursorReads->find(new BehaviorTraceQueryDTO(cursorOccurredAt: $last, cursorId: 1)));
            $this->assertCount(1, iterator_to_array($cursorReads->read(new BehaviorTraceCursorDTO($first, 1)), false));
            $this->assertSame(1, (new BehaviorTraceAdminQueryMysqlRepository($pdo))->paginate(new BehaviorTraceAdminQueryRequestDTO(after: $first, before: $last))->filtered);
        }
    }

    /** @return iterable<string, array{string, Closure(PDO): iterable<object>, Closure(PDO): object, class-string<Throwable>}> */
    public static function domains(): iterable
    {
        yield 'AuditTrail' => [
            'AuditTrail',
            static fn(PDO $pdo): array => (new AuditTrailQueryMysqlRepository($pdo))->find(new AuditTrailQueryDTO()),
            static fn(PDO $pdo): object => (new AuditTrailAdminQueryMysqlRepository($pdo))->paginate(new AuditTrailAdminQueryRequestDTO()),
            AuditTrailStorageException::class,
        ];
        yield 'AuthoritativeAudit' => [
            'AuthoritativeAudit',
            static fn(PDO $pdo): array => (new AuthoritativeAuditQueryMysqlRepository($pdo))->find(new AuthoritativeAuditQueryDTO()),
            static fn(PDO $pdo): object => (new AuthoritativeAuditAdminQueryMysqlRepository($pdo))->paginate(new AuthoritativeAuditAdminQueryRequestDTO()),
            AuthoritativeAuditStorageException::class,
        ];
        yield 'BehaviorTrace' => [
            'BehaviorTrace',
            static fn(PDO $pdo): array => (new BehaviorTraceQueryMysqlRepository($pdo))->find(new BehaviorTraceQueryDTO()),
            static fn(PDO $pdo): object => (new BehaviorTraceAdminQueryMysqlRepository($pdo))->paginate(new BehaviorTraceAdminQueryRequestDTO()),
            BehaviorTraceStorageException::class,
        ];
        yield 'DeliveryOperations' => [
            'DeliveryOperations',
            static fn(PDO $pdo): array => (new DeliveryOperationsQueryMysqlRepository($pdo))->find(new DeliveryOperationsQueryDTO()),
            static fn(PDO $pdo): object => (new DeliveryOperationsAdminQueryMysqlRepository($pdo))->paginate(new DeliveryOperationsAdminQueryRequestDTO()),
            DeliveryOperationsStorageException::class,
        ];
        yield 'DiagnosticsTelemetry' => [
            'DiagnosticsTelemetry',
            static fn(PDO $pdo): array => (new DiagnosticsTelemetryQueryMysqlRepository($pdo))->find(new DiagnosticsTelemetryQueryDTO()),
            static fn(PDO $pdo): object => (new DiagnosticsTelemetryAdminQueryMysqlRepository($pdo))->paginate(new DiagnosticsTelemetryAdminQueryRequestDTO()),
            DiagnosticsTelemetryStorageException::class,
        ];
        yield 'SecuritySignals' => [
            'SecuritySignals',
            static fn(PDO $pdo): array => (new SecuritySignalsQueryMysqlRepository($pdo))->find(new SecuritySignalsQueryDTO()),
            static fn(PDO $pdo): object => (new SecuritySignalsAdminQueryMysqlRepository($pdo))->paginate(new SecuritySignalsAdminQueryRequestDTO()),
            SecuritySignalsStorageException::class,
        ];
    }

    /**
     * @param Closure(PDO, string): int $find
     * @param Closure(PDO, string): int $paginate
     */
    #[DataProvider('textFilters')]
    public function testTextFiltersCompareTheWholeValueWithTheCollationOfTheTable(string $domain, Closure $find, Closure $paginate, string $text): void
    {
        $this->insertRows($domain, '1');
        $pdo = $this->connection();
        $accented = strtr($text, ['u' => 'ü', 'a' => 'á']);

        foreach (['find' => $find, 'paginate' => $paginate] as $name => $count) {
            $this->assertSame(1, $count($pdo, strtoupper($text)), "$name in uppercase");
            $this->assertSame(1, $count($pdo, $text), "$name in lowercase");
            $this->assertSame(1, $count($pdo, $accented), "$name with an accent");
            $this->assertSame(1, $count($pdo, $text . ' '), "$name with a space at the end");
            $this->assertSame(0, $count($pdo, substr($text, 0, -1)), "$name with a part of the value");
        }
    }

    /** @return iterable<string, array{string, Closure(PDO, string): int, Closure(PDO, string): int, string}> */
    public static function textFilters(): iterable
    {
        yield 'AuditTrail' => [
            'AuditTrail',
            static fn(PDO $pdo, string $text): int => count((new AuditTrailQueryMysqlRepository($pdo))->find(new AuditTrailQueryDTO(actorType: $text))),
            static fn(PDO $pdo, string $text): int => (new AuditTrailAdminQueryMysqlRepository($pdo))->paginate(new AuditTrailAdminQueryRequestDTO(actorType: $text))->filtered,
            'user',
        ];
        yield 'AuthoritativeAudit' => [
            'AuthoritativeAudit',
            static fn(PDO $pdo, string $text): int => count((new AuthoritativeAuditQueryMysqlRepository($pdo))->find(new AuthoritativeAuditQueryDTO(actorType: $text))),
            static fn(PDO $pdo, string $text): int => (new AuthoritativeAuditAdminQueryMysqlRepository($pdo))->paginate(new AuthoritativeAuditAdminQueryRequestDTO(actorType: $text))->filtered,
            'user',
        ];
        yield 'BehaviorTrace' => [
            'BehaviorTrace',
            static fn(PDO $pdo, string $text): int => count((new BehaviorTraceQueryMysqlRepository($pdo))->find(new BehaviorTraceQueryDTO(actorType: $text))),
            static fn(PDO $pdo, string $text): int => (new BehaviorTraceAdminQueryMysqlRepository($pdo))->paginate(new BehaviorTraceAdminQueryRequestDTO(actorType: $text))->filtered,
            'user',
        ];
        yield 'DeliveryOperations' => [
            'DeliveryOperations',
            static fn(PDO $pdo, string $text): int => count((new DeliveryOperationsQueryMysqlRepository($pdo))->find(new DeliveryOperationsQueryDTO(channel: $text))),
            static fn(PDO $pdo, string $text): int => (new DeliveryOperationsAdminQueryMysqlRepository($pdo))->paginate(new DeliveryOperationsAdminQueryRequestDTO(channel: $text))->filtered,
            'email',
        ];
        yield 'DiagnosticsTelemetry' => [
            'DiagnosticsTelemetry',
            static fn(PDO $pdo, string $text): int => count((new DiagnosticsTelemetryQueryMysqlRepository($pdo))->find(new DiagnosticsTelemetryQueryDTO(actorType: $text))),
            static fn(PDO $pdo, string $text): int => (new DiagnosticsTelemetryAdminQueryMysqlRepository($pdo))->paginate(new DiagnosticsTelemetryAdminQueryRequestDTO(actorType: $text))->filtered,
            'user',
        ];
        yield 'SecuritySignals' => [
            'SecuritySignals',
            static fn(PDO $pdo, string $text): int => count((new SecuritySignalsQueryMysqlRepository($pdo))->find(new SecuritySignalsQueryDTO(actorType: $text))),
            static fn(PDO $pdo, string $text): int => (new SecuritySignalsAdminQueryMysqlRepository($pdo))->paginate(new SecuritySignalsAdminQueryRequestDTO(actorType: $text))->filtered,
            'user',
        ];
    }

    public function testBehaviorTraceStoresAndReturnsWhatThePolicyGives(): void
    {
        $policy = new class extends BehaviorTraceDefaultPolicy {
            public function normalizeActorType(string|BehaviorTraceActorTypeInterface $actorType): BehaviorTraceActorTypeInterface
            {
                return new class implements BehaviorTraceActorTypeInterface {
                    public function value(): string
                    {
                        return 'partner-1/x!';
                    }
                };
            }
        };
        $pdo = $this->connection();
        $logger = new SpyLogger();

        BehaviorTraceFactory::create($pdo, new FixedClock(), $logger, $policy)->record('update', 'USER');

        $this->assertSame([], $logger->logs);
        $this->assertSame([['actor_type' => 'partner-1/x!']], $this->rows('SELECT actor_type FROM maa_event_logging_behavior_trace'));
        $repository = new BehaviorTraceQueryMysqlRepository($pdo);
        $reads = [
            'find' => $repository->find(new BehaviorTraceQueryDTO()),
            'read' => $repository->read(null),
            'paginate' => (new BehaviorTraceAdminQueryMysqlRepository($pdo))->paginate(new BehaviorTraceAdminQueryRequestDTO()),
        ];
        foreach ($reads as $path => $events) {
            $events = iterator_to_array($events, false);
            $this->assertCount(1, $events, $path);
            $this->assertInstanceOf(BehaviorTraceViewDTO::class, $events[0], $path);
            $this->assertSame('partner-1/x!', $events[0]->actorType, $path);
        }
    }

    #[DataProvider('diagnosticsPolicies')]
    public function testDiagnosticsTelemetryStoresAndReturnsWhatThePolicyGives(
        ?DiagnosticsTelemetryPolicyInterface $policy,
        DiagnosticsTelemetrySeverityInterface|string $severity,
        string $storedActorType,
        string $storedSeverity,
    ): void {
        $pdo = $this->connection();
        $logger = new SpyLogger();

        DiagnosticsTelemetryFactory::create($pdo, new FixedClock(), $logger, $policy)->record('boot', $severity, 'SYSTEM');

        $this->assertSame([], $logger->logs);
        $this->assertSame(
            [['actor_type' => $storedActorType, 'severity' => $storedSeverity]],
            $this->rows('SELECT actor_type, severity FROM maa_event_logging_diagnostics_telemetry'),
        );
        $repository = new DiagnosticsTelemetryQueryMysqlRepository($pdo);
        $reads = [
            'find' => $repository->find(new DiagnosticsTelemetryQueryDTO()),
            'read' => $repository->read(null),
            'paginate' => (new DiagnosticsTelemetryAdminQueryMysqlRepository($pdo))->paginate(new DiagnosticsTelemetryAdminQueryRequestDTO()),
        ];
        foreach ($reads as $path => $events) {
            $events = iterator_to_array($events, false);
            $this->assertCount(1, $events, $path);
            $this->assertInstanceOf(DiagnosticsTelemetryViewDTO::class, $events[0], $path);
            $this->assertSame([$storedActorType, $storedSeverity], [$events[0]->actorType, $events[0]->severity], $path);
        }
    }

    /** @return iterable<string, array{?DiagnosticsTelemetryPolicyInterface, DiagnosticsTelemetrySeverityInterface|string, string, string}> */
    public static function diagnosticsPolicies(): iterable
    {
        $severity = static fn(string $value): DiagnosticsTelemetrySeverityInterface => new class ($value) implements DiagnosticsTelemetrySeverityInterface {
            public function __construct(private readonly string $value) {}

            public function value(): string
            {
                return $this->value;
            }
        };

        yield 'default policy keeps the case of a severity object' => [null, $severity('notice'), 'SYSTEM', 'notice'];

        $policy = new class ($severity('NoTice')) extends DiagnosticsTelemetryDefaultPolicy {
            public function __construct(private readonly DiagnosticsTelemetrySeverityInterface $severity) {}

            public function normalizeActorType(string|DiagnosticsTelemetryActorTypeInterface $actorType): DiagnosticsTelemetryActorTypeInterface
            {
                return new class implements DiagnosticsTelemetryActorTypeInterface {
                    public function value(): string
                    {
                        return 'partner-1/x!';
                    }
                };
            }

            public function normalizeSeverity(string|DiagnosticsTelemetrySeverityInterface $severity): DiagnosticsTelemetrySeverityInterface
            {
                return $this->severity;
            }
        };
        yield 'custom policy' => [$policy, 'INFO', 'partner-1/x!', 'NoTice'];
    }

    /**
     * The view returns one row and then fails, which an unbuffered silent connection only reports as false.
     *
     * @param Closure(PDO): iterable<object> $read
     * @param class-string<Throwable> $storageException
     */
    #[DataProvider('unbufferedReads')]
    public function testAFailureAfterTheFirstRowIsNotTheEndOfTheResult(string $domain, string $order, Closure $read, string $storageException): void
    {
        $this->insertRows($domain, '1', '2');
        $table = self::ROWS[$domain][0];
        $pdo = $this->connection();
        $pdo->exec("RENAME TABLE $table TO read_boundary_source");

        try {
            $pdo->exec("CREATE VIEW $table AS SELECT t.*, (SELECT s.id FROM read_boundary_source s WHERE s.id $order t.id) AS broken FROM read_boundary_source t");
            $exception = $this->failureOf(fn() => iterator_to_array($read($this->silentUnbufferedConnection())));

            $this->assertInstanceOf($storageException, $exception);
            $previous = $exception->getPrevious();
            $this->assertInstanceOf(PDOException::class, $previous);
            $this->assertStringStartsWith('Statement fetch failed: SQLSTATE[21000]', $previous->getMessage());
        } finally {
            $pdo->exec("DROP VIEW IF EXISTS $table");
            $pdo->exec("RENAME TABLE read_boundary_source TO $table");
        }
    }

    /** @return iterable<string, array{string, string, Closure(PDO): iterable<object>, class-string<Throwable>}> */
    public static function unbufferedReads(): iterable
    {
        foreach (self::domains() as $domain => [, $find, , $storageException]) {
            yield "$domain find" => [$domain, '>=', $find, $storageException];
        }
        yield 'AuditTrail read' => ['AuditTrail', '<=', static fn(PDO $pdo): iterable => (new AuditTrailQueryMysqlRepository($pdo))->read(null), AuditTrailStorageException::class];
        yield 'AuthoritativeAudit read' => ['AuthoritativeAudit', '<=', static fn(PDO $pdo): iterable => (new AuthoritativeAuditQueryMysqlRepository($pdo))->read(null), AuthoritativeAuditStorageException::class];
        yield 'BehaviorTrace read' => ['BehaviorTrace', '<=', static fn(PDO $pdo): iterable => (new BehaviorTraceQueryMysqlRepository($pdo))->read(null), BehaviorTraceStorageException::class];
        yield 'DeliveryOperations read' => ['DeliveryOperations', '<=', static fn(PDO $pdo): iterable => (new DeliveryOperationsQueryMysqlRepository($pdo))->read(null), DeliveryOperationsStorageException::class];
        yield 'DiagnosticsTelemetry read' => ['DiagnosticsTelemetry', '<=', static fn(PDO $pdo): iterable => (new DiagnosticsTelemetryQueryMysqlRepository($pdo))->read(null), DiagnosticsTelemetryStorageException::class];
        yield 'SecuritySignals read' => ['SecuritySignals', '<=', static fn(PDO $pdo): iterable => (new SecuritySignalsQueryMysqlRepository($pdo))->read(null), SecuritySignalsStorageException::class];
    }

    public function testAuthoritativeAuditFailsClosedOnInvalidUtf8(): void
    {
        $recorder = new AuthoritativeAuditRecorder(new AuthoritativeAuditOutboxWriterMysqlRepository($this->connection()), new FixedClock());

        $exception = $this->failureOf(static fn() => $recorder->record("bad\xB1", 'HIGH', 'ADMIN', 1, 'doc', 1, [], 'corr'));

        $this->assertInstanceOf(AuthoritativeAuditStorageException::class, $exception);
        $statement = $this->connection()->query('SELECT COUNT(*) FROM maa_event_logging_authoritative_audit_outbox');
        $this->assertNotFalse($statement);
        $this->assertSame(0, $statement->fetchColumn());
    }

    private function insertRows(string $domain, string ...$ids): void
    {
        [$table, $columns, $values] = self::ROWS[$domain];
        foreach ($ids as $id) {
            $this->connection()->exec("INSERT INTO $table (id, event_id, occurred_at, $columns) VALUES ($id, 'evt-$id', '2024-01-01 12:00:00', $values)");
        }
    }

    /** @return array<mixed> */
    private function rows(string $sql): array
    {
        $statement = $this->connection()->query($sql);
        $this->assertNotFalse($statement);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @param Closure(): mixed $operation */
    private function failureOf(Closure $operation): Throwable
    {
        try {
            $operation();
        } catch (Throwable $exception) {
            return $exception;
        }

        $this->fail('The read reported success.');
    }

    private function silentUnbufferedConnection(): PDO
    {
        return MysqlTestDatabase::connect([PDO::ATTR_ERRMODE => PDO::ERRMODE_SILENT, Mysql::ATTR_USE_BUFFERED_QUERY => false]);
    }

    private function connection(): PDO
    {
        return $this->pdo ?? throw new RuntimeException('The integration connection is missing.');
    }
}
