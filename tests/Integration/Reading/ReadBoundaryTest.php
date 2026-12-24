<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Integration\Reading;

use Closure;
use Maatify\EventLogging\AuditTrail\DTO\AuditTrailAdminQueryRequestDTO;
use Maatify\EventLogging\AuditTrail\DTO\AuditTrailQueryDTO;
use Maatify\EventLogging\AuditTrail\Exception\AuditTrailStorageException;
use Maatify\EventLogging\AuditTrail\Infrastructure\Mysql\AuditTrailAdminQueryMysqlRepository;
use Maatify\EventLogging\AuditTrail\Infrastructure\Mysql\AuditTrailQueryMysqlRepository;
use Maatify\EventLogging\AuthoritativeAudit\DTO\AuthoritativeAuditAdminQueryRequestDTO;
use Maatify\EventLogging\AuthoritativeAudit\DTO\AuthoritativeAuditQueryDTO;
use Maatify\EventLogging\AuthoritativeAudit\Exception\AuthoritativeAuditStorageException;
use Maatify\EventLogging\AuthoritativeAudit\Infrastructure\Mysql\AuthoritativeAuditAdminQueryMysqlRepository;
use Maatify\EventLogging\AuthoritativeAudit\Infrastructure\Mysql\AuthoritativeAuditOutboxWriterMysqlRepository;
use Maatify\EventLogging\AuthoritativeAudit\Infrastructure\Mysql\AuthoritativeAuditQueryMysqlRepository;
use Maatify\EventLogging\AuthoritativeAudit\Recorder\AuthoritativeAuditRecorder;
use Maatify\EventLogging\BehaviorTrace\DTO\BehaviorTraceAdminQueryRequestDTO;
use Maatify\EventLogging\BehaviorTrace\DTO\BehaviorTraceQueryDTO;
use Maatify\EventLogging\BehaviorTrace\Enum\BehaviorTraceActorTypeInterface;
use Maatify\EventLogging\BehaviorTrace\Exception\BehaviorTraceStorageException;
use Maatify\EventLogging\BehaviorTrace\Infrastructure\Mysql\BehaviorTraceAdminQueryMysqlRepository;
use Maatify\EventLogging\BehaviorTrace\Infrastructure\Mysql\BehaviorTraceQueryMysqlRepository;
use Maatify\EventLogging\BehaviorTrace\Recorder\BehaviorTraceDefaultPolicy;
use Maatify\EventLogging\DeliveryOperations\DTO\DeliveryOperationsAdminQueryRequestDTO;
use Maatify\EventLogging\DeliveryOperations\DTO\DeliveryOperationsQueryDTO;
use Maatify\EventLogging\DeliveryOperations\Exception\DeliveryOperationsStorageException;
use Maatify\EventLogging\DeliveryOperations\Infrastructure\Mysql\DeliveryOperationsAdminQueryMysqlRepository;
use Maatify\EventLogging\DeliveryOperations\Infrastructure\Mysql\DeliveryOperationsQueryMysqlRepository;
use Maatify\EventLogging\DiagnosticsTelemetry\DTO\DiagnosticsTelemetryAdminQueryRequestDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\DTO\DiagnosticsTelemetryQueryDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\Enum\DiagnosticsTelemetryActorTypeInterface;
use Maatify\EventLogging\DiagnosticsTelemetry\Exception\DiagnosticsTelemetryStorageException;
use Maatify\EventLogging\DiagnosticsTelemetry\Infrastructure\Mysql\DiagnosticsTelemetryAdminQueryMysqlRepository;
use Maatify\EventLogging\DiagnosticsTelemetry\Infrastructure\Mysql\DiagnosticsTelemetryQueryMysqlRepository;
use Maatify\EventLogging\DiagnosticsTelemetry\Recorder\DiagnosticsTelemetryDefaultPolicy;
use Maatify\EventLogging\Exception\RowHydrationException;
use Maatify\EventLogging\SecuritySignals\DTO\SecuritySignalsAdminQueryRequestDTO;
use Maatify\EventLogging\SecuritySignals\DTO\SecuritySignalsQueryDTO;
use Maatify\EventLogging\SecuritySignals\Exception\SecuritySignalsStorageException;
use Maatify\EventLogging\SecuritySignals\Infrastructure\Mysql\SecuritySignalsAdminQueryMysqlRepository;
use Maatify\EventLogging\SecuritySignals\Infrastructure\Mysql\SecuritySignalsQueryMysqlRepository;
use Maatify\EventLogging\Tests\Integration\Support\MysqlIntegrationTestCase;
use Maatify\EventLogging\Tests\Support\FixedClock;
use Maatify\PhpPersistence\Pagination\Exception\InvalidPaginationQueryException;
use Maatify\PhpPersistence\Pagination\Exception\PaginationExecutionException;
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
        'src/AuditTrail/Database/schema.maa_event_logging_audit_trail.sql',
        'src/AuthoritativeAudit/Database/schema.maa_event_logging_authoritative_audit.sql',
        'src/BehaviorTrace/Database/schema.maa_event_logging_behavior_trace.sql',
        'src/DeliveryOperations/Database/schema.maa_event_logging_delivery_operations.sql',
        'src/DiagnosticsTelemetry/Database/schema.maa_event_logging_diagnostics_telemetry.sql',
        'src/SecuritySignals/Database/schema.maa_event_logging_security_signals.sql',
    ];

    /** Table, required columns and their values. */
    private const array ROWS = [
        'AuditTrail' => ['maa_event_logging_audit_trail', 'actor_type, event_key, entity_type, metadata', "'USER', 'view', 'doc', '{}'"],
        'AuthoritativeAudit' => ['maa_event_logging_authoritative_audit_log', 'actor_type, action, target_type, changes', "'USER', 'update', 'doc', '{}'"],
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
        return [...array_column(self::ROWS, 0), 'maa_event_logging_authoritative_audit_outbox'];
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
            $exception = $this->failureOf(fn () => $read($this->connection()));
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

    /** @return iterable<string, array{string, Closure(PDO): iterable<object>, Closure(PDO): object, class-string<Throwable>}> */
    public static function domains(): iterable
    {
        yield 'AuditTrail' => [
            'AuditTrail',
            static fn (PDO $pdo): array => (new AuditTrailQueryMysqlRepository($pdo))->find(new AuditTrailQueryDTO()),
            static fn (PDO $pdo): object => (new AuditTrailAdminQueryMysqlRepository($pdo))->paginate(new AuditTrailAdminQueryRequestDTO()),
            AuditTrailStorageException::class,
        ];
        yield 'AuthoritativeAudit' => [
            'AuthoritativeAudit',
            static fn (PDO $pdo): array => (new AuthoritativeAuditQueryMysqlRepository($pdo))->find(new AuthoritativeAuditQueryDTO()),
            static fn (PDO $pdo): object => (new AuthoritativeAuditAdminQueryMysqlRepository($pdo))->paginate(new AuthoritativeAuditAdminQueryRequestDTO()),
            AuthoritativeAuditStorageException::class,
        ];
        yield 'BehaviorTrace' => [
            'BehaviorTrace',
            static fn (PDO $pdo): array => (new BehaviorTraceQueryMysqlRepository($pdo))->find(new BehaviorTraceQueryDTO()),
            static fn (PDO $pdo): object => (new BehaviorTraceAdminQueryMysqlRepository($pdo))->paginate(new BehaviorTraceAdminQueryRequestDTO()),
            BehaviorTraceStorageException::class,
        ];
        yield 'DeliveryOperations' => [
            'DeliveryOperations',
            static fn (PDO $pdo): array => (new DeliveryOperationsQueryMysqlRepository($pdo))->find(new DeliveryOperationsQueryDTO()),
            static fn (PDO $pdo): object => (new DeliveryOperationsAdminQueryMysqlRepository($pdo))->paginate(new DeliveryOperationsAdminQueryRequestDTO()),
            DeliveryOperationsStorageException::class,
        ];
        yield 'DiagnosticsTelemetry' => [
            'DiagnosticsTelemetry',
            static fn (PDO $pdo): array => (new DiagnosticsTelemetryQueryMysqlRepository($pdo))->find(new DiagnosticsTelemetryQueryDTO()),
            static fn (PDO $pdo): object => (new DiagnosticsTelemetryAdminQueryMysqlRepository($pdo))->paginate(new DiagnosticsTelemetryAdminQueryRequestDTO()),
            DiagnosticsTelemetryStorageException::class,
        ];
        yield 'SecuritySignals' => [
            'SecuritySignals',
            static fn (PDO $pdo): array => (new SecuritySignalsQueryMysqlRepository($pdo))->find(new SecuritySignalsQueryDTO()),
            static fn (PDO $pdo): object => (new SecuritySignalsAdminQueryMysqlRepository($pdo))->paginate(new SecuritySignalsAdminQueryRequestDTO()),
            SecuritySignalsStorageException::class,
        ];
    }

    #[DataProvider('policyFailures')]
    public function testAHostPolicyExceptionKeepsItsIdentity(Throwable $failure): void
    {
        $this->insertRows('BehaviorTrace', '1');
        $this->insertRows('DiagnosticsTelemetry', '1');
        $behaviorPolicy = new class ($failure) extends BehaviorTraceDefaultPolicy {
            public function __construct(private readonly Throwable $failure)
            {
            }

            public function normalizeActorType(string|BehaviorTraceActorTypeInterface $actorType): BehaviorTraceActorTypeInterface
            {
                throw $this->failure;
            }
        };
        $diagnosticsPolicy = new class ($failure) extends DiagnosticsTelemetryDefaultPolicy {
            public function __construct(private readonly Throwable $failure)
            {
            }

            public function normalizeActorType(string|DiagnosticsTelemetryActorTypeInterface $actorType): DiagnosticsTelemetryActorTypeInterface
            {
                throw $this->failure;
            }
        };
        $pdo = $this->connection();
        $behavior = new BehaviorTraceQueryMysqlRepository($pdo, $behaviorPolicy);
        $diagnostics = new DiagnosticsTelemetryQueryMysqlRepository($pdo, $diagnosticsPolicy);

        $paths = [
            'BehaviorTrace find' => static fn () => $behavior->find(new BehaviorTraceQueryDTO()),
            'BehaviorTrace read' => static fn () => iterator_to_array($behavior->read(null)),
            'BehaviorTrace paginate' => static fn () => (new BehaviorTraceAdminQueryMysqlRepository($pdo, $behaviorPolicy))->paginate(new BehaviorTraceAdminQueryRequestDTO()),
            'DiagnosticsTelemetry find' => static fn () => $diagnostics->find(new DiagnosticsTelemetryQueryDTO()),
            'DiagnosticsTelemetry read' => static fn () => iterator_to_array($diagnostics->read(null)),
            'DiagnosticsTelemetry paginate' => static fn () => (new DiagnosticsTelemetryAdminQueryMysqlRepository($pdo, $diagnosticsPolicy))->paginate(new DiagnosticsTelemetryAdminQueryRequestDTO()),
        ];
        foreach ($paths as $path => $read) {
            $this->assertSame($failure, $this->failureOf($read), $path);
        }
    }

    /** @return iterable<string, array{Throwable}> */
    public static function policyFailures(): iterable
    {
        yield 'PDOException' => [new PDOException('host policy lookup failed')];
        yield 'PaginationExecutionException' => [new PaginationExecutionException('host policy pagination failed')];
        yield 'InvalidPaginationQueryException' => [new InvalidPaginationQueryException('host policy query failed')];
        yield 'RuntimeException' => [new RuntimeException('host policy failed')];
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
            $exception = $this->failureOf(fn () => iterator_to_array($read($this->silentUnbufferedConnection())));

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
        yield 'BehaviorTrace read' => ['BehaviorTrace', '<=', static fn (PDO $pdo): iterable => (new BehaviorTraceQueryMysqlRepository($pdo))->read(null), BehaviorTraceStorageException::class];
        yield 'DiagnosticsTelemetry read' => ['DiagnosticsTelemetry', '<=', static fn (PDO $pdo): iterable => (new DiagnosticsTelemetryQueryMysqlRepository($pdo))->read(null), DiagnosticsTelemetryStorageException::class];
    }

    public function testAuthoritativeAuditFailsClosedOnInvalidUtf8(): void
    {
        $recorder = new AuthoritativeAuditRecorder(new AuthoritativeAuditOutboxWriterMysqlRepository($this->connection()), new FixedClock());

        $exception = $this->failureOf(static fn () => $recorder->record("bad\xB1", 'doc', 1, 'HIGH', 'ADMIN', 1, [], 'corr'));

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
        return new PDO(
            (string) getenv('EVENT_LOGGING_TEST_MYSQL_DSN'),
            getenv('EVENT_LOGGING_TEST_MYSQL_USER') ?: 'root',
            getenv('EVENT_LOGGING_TEST_MYSQL_PASSWORD') ?: '',
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_SILENT, PDO::ATTR_EMULATE_PREPARES => false, Mysql::ATTR_USE_BUFFERED_QUERY => false],
        );
    }

    private function connection(): PDO
    {
        return $this->pdo ?? throw new RuntimeException('The integration connection is missing.');
    }
}
