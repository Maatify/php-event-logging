<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Integration\Recording;

use Closure;
use DateTimeImmutable;
use Maatify\EventLogging\AuditTrail\Criteria\AuditTrailQueryDTO;
use Maatify\EventLogging\AuditTrail\Repository\Mysql\AuditTrailWriterMysqlRepository;
use Maatify\EventLogging\AuditTrail\Repository\Mysql\AuditTrailQueryMysqlRepository;
use Maatify\EventLogging\AuditTrail\Service\AuditTrailRecorder;
use Maatify\EventLogging\AuthoritativeAudit\Exception\AuthoritativeAuditStorageException;
use Maatify\EventLogging\AuthoritativeAudit\Repository\Mysql\AuthoritativeAuditOutboxWriterMysqlRepository;
use Maatify\EventLogging\AuthoritativeAudit\Service\AuthoritativeAuditRecorder;
use Maatify\EventLogging\BehaviorTrace\Criteria\BehaviorTraceCursorDTO;
use Maatify\EventLogging\BehaviorTrace\Criteria\BehaviorTraceQueryDTO;
use Maatify\EventLogging\BehaviorTrace\Repository\Mysql\BehaviorTraceQueryMysqlRepository;
use Maatify\EventLogging\BehaviorTrace\Repository\Mysql\BehaviorTraceWriterMysqlRepository;
use Maatify\EventLogging\BehaviorTrace\Service\BehaviorTraceRecorder;
use Maatify\EventLogging\Common\RequestContext;
use Maatify\EventLogging\DeliveryOperations\Criteria\DeliveryOperationsAdminQueryRequestDTO;
use Maatify\EventLogging\DeliveryOperations\Criteria\DeliveryOperationsQueryDTO;
use Maatify\EventLogging\DeliveryOperations\Repository\Mysql\DeliveryOperationsAdminQueryMysqlRepository;
use Maatify\EventLogging\DeliveryOperations\Repository\Mysql\DeliveryOperationsWriterMysqlRepository;
use Maatify\EventLogging\DeliveryOperations\Repository\Mysql\DeliveryOperationsQueryMysqlRepository;
use Maatify\EventLogging\DeliveryOperations\Service\DeliveryOperationsRecorder;
use Maatify\EventLogging\DiagnosticsTelemetry\Criteria\DiagnosticsTelemetryCursorDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\Criteria\DiagnosticsTelemetryQueryDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\Repository\Mysql\DiagnosticsTelemetryWriterMysqlRepository;
use Maatify\EventLogging\DiagnosticsTelemetry\Repository\Mysql\DiagnosticsTelemetryQueryMysqlRepository;
use Maatify\EventLogging\DiagnosticsTelemetry\Service\DiagnosticsTelemetryRecorder;
use Maatify\EventLogging\SecuritySignals\Criteria\SecuritySignalsQueryDTO;
use Maatify\EventLogging\SecuritySignals\Repository\Mysql\SecuritySignalsWriterMysqlRepository;
use Maatify\EventLogging\SecuritySignals\Repository\Mysql\SecuritySignalsQueryMysqlRepository;
use Maatify\EventLogging\SecuritySignals\Service\SecuritySignalsRecorder;
use Maatify\EventLogging\Tests\Integration\Support\MysqlIntegrationTestCase;
use Maatify\EventLogging\Tests\Support\FixedClock;
use Maatify\EventLogging\Tests\Support\SingleUseMetadata;
use Maatify\EventLogging\Factory\EventLoggingProviderFactory;
use Maatify\EventLogging\Tests\Support\RecordedEvents;
use Maatify\EventLogging\Tests\Support\SpyLogger;
use Maatify\EventLogging\AuditTrail\DTO\AuditTrailRecordDTO;
use Maatify\EventLogging\SecuritySignals\DTO\SecuritySignalRecordDTO;
use Maatify\EventLogging\BehaviorTrace\DTO\BehaviorTraceRecordDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\DTO\DiagnosticsTelemetryRecordDTO;
use Maatify\EventLogging\DeliveryOperations\DTO\DeliveryOperationRecordDTO;
use Maatify\EventLogging\DeliveryOperations\Service\DeliveryOperationsDefaultPolicy;
use Maatify\EventLogging\Exception\EventLoggingExceptionInterface;
use Maatify\EventLogging\Tests\Support\CyclicArrays;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use stdClass;

/**
 * Records through every Recorder with a host clock that is not UTC, then reads the row back from MySQL.
 */
#[CoversNothing]
final class RecorderToMysqlTest extends MysqlIntegrationTestCase
{
    private const string LOCAL_TIME = '2024-06-01T02:30:00.123456+03:00';
    private const string STORED_TIME = '2024-05-31 23:30:00.123456';

    protected function getDomainSchemaFile(): string
    {
        return $this->getDomainSchemaFiles()[0];
    }

    /** @return list<string> */
    protected function getDomainSchemaFiles(): array
    {
        return [
            'schema/schema.maa_event_logging_audit_trail.sql',
            'schema/schema.maa_event_logging_authoritative_audit.sql',
            'schema/schema.maa_event_logging_behavior_trace.sql',
            'schema/schema.maa_event_logging_delivery_operations.sql',
            'schema/schema.maa_event_logging_diagnostics_telemetry.sql',
            'schema/schema.maa_event_logging_security_signals.sql',
        ];
    }

    /** @return array<int, string> */
    protected function getTableNames(): array
    {
        return [
            'maa_event_logging_audit_trail',
            'maa_event_logging_authoritative_audit_outbox',
            'maa_event_logging_authoritative_audit_pending',
            'maa_event_logging_authoritative_audit_log',
            'maa_event_logging_behavior_trace',
            'maa_event_logging_delivery_operations',
            'maa_event_logging_diagnostics_telemetry',
            'maa_event_logging_security_signals',
        ];
    }

    public function testEveryRecorderStoresUtcAndTheSameInstantFindsTheRow(): void
    {
        $this->recordAll($this->connection(), null);
        $pdo = $this->connection();

        foreach ($this->getTableNames() as $table) {
            if ($table === 'maa_event_logging_authoritative_audit_log') {
                continue;
            }
            $column = str_contains($table, 'authoritative') ? 'created_at' : 'occurred_at';
            $statement = $pdo->query("SELECT $column FROM $table");
            $this->assertNotFalse($statement);
            $this->assertSame([self::STORED_TIME], $statement->fetchAll(PDO::FETCH_COLUMN), $table);
        }

        $at = new DateTimeImmutable(self::LOCAL_TIME);
        foreach ($this->finders($pdo) as $domain => $find) {
            $this->assertSame(1, $find($at, null, null), "$domain date range");
            $this->assertSame(1, $find(null, $at, PHP_INT_MAX), "$domain cursor on the same instant");
            $this->assertSame(0, $find(null, $at, 1), "$domain cursor after the row");
        }

        $this->assertCount(0, iterator_to_array((new BehaviorTraceQueryMysqlRepository($pdo))->read(new BehaviorTraceCursorDTO($at, 1))));
        $this->assertCount(1, iterator_to_array((new BehaviorTraceQueryMysqlRepository($pdo))->read(new BehaviorTraceCursorDTO($at, 0), -5)));
        $this->assertCount(0, iterator_to_array((new DiagnosticsTelemetryQueryMysqlRepository($pdo))->read(new DiagnosticsTelemetryCursorDTO($at, 1))));
        $this->assertCount(1, iterator_to_array((new DiagnosticsTelemetryQueryMysqlRepository($pdo))->read(new DiagnosticsTelemetryCursorDTO($at, 0), -5)));
    }

    public function testEveryFieldIsStoredInItsOwnColumn(): void
    {
        $pdo = $this->connection();
        $time = new DateTimeImmutable('2030-05-06T07:08:09.000010+00:00');
        $logger = new SpyLogger();
        $provider = EventLoggingProviderFactory::createDefault($pdo, new FixedClock($time), $logger);
        $recorders = [
            'AuthoritativeAudit' => $provider->authoritativeAudit(),
            'AuditTrail' => $provider->auditTrail(),
            'SecuritySignals' => $provider->securitySignals(),
            'BehaviorTrace' => $provider->behaviorTrace(),
            'DiagnosticsTelemetry' => $provider->diagnosticsTelemetry(),
            'DeliveryOperations' => $provider->deliveryOperations(),
        ];

        foreach (RecordedEvents::all() as $domain => $event) {
            $variants = RecordedEvents::variants($event);
            foreach ($variants as ['given' => $given]) {
                (new \ReflectionMethod($recorders[$domain], 'record'))->invokeArgs($recorders[$domain], $given);
            }
            $statement = $pdo->query("SELECT * FROM {$event['table']} ORDER BY id");
            $this->assertNotFalse($statement);
            $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
            $this->assertCount(count($variants), $rows, $domain);
            $ids = [];

            foreach (array_keys($variants) as $index => $variant) {
                $expected = [$domain === 'AuthoritativeAudit' ? 'created_at' : 'occurred_at' => $time->format('Y-m-d H:i:s.u')];
                foreach ($variants[$variant]['stored'] as $field => $stored) {
                    $column = strtolower((string) preg_replace('/[A-Z]/', '_$0', $field));
                    $expected[$column] = match (true) {
                        $stored instanceof DateTimeImmutable => $stored->format('Y-m-d H:i:s.u'),
                        $stored === ['n' => 1], $stored === '{"n":1}' => '{"n": 1}',
                        default => $stored,
                    };
                }
                $row = $rows[$index];
                $this->assertIsArray($row);
                $this->assertIsString($row['event_id']);
                $this->assertMatchesRegularExpression('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/D', $row['event_id'], $domain);
                $ids[] = $row['event_id'];
                unset($row['id'], $row['event_id']);
                ksort($expected);
                ksort($row);
                $this->assertSame($expected, $row, "$domain, $variant");
            }
            $this->assertSame($ids, array_unique($ids), $domain);
        }
        $this->assertSame([], $logger->logs);
    }

    public function testTheRequestContextIsStoredWithEveryEventThatHasAColumnForIt(): void
    {
        $pdo = $this->connection();
        $logger = new SpyLogger();
        $request = [
            'correlation_id' => 'corr-1',
            'request_id' => 'req-1',
            'route_name' => 'customers.show',
            'ip_address' => '203.0.113.10',
            'user_agent' => 'Agent/1.0',
        ];
        $referrer = ['referrer_route_name' => 'customers.list', 'referrer_path' => '/customers', 'referrer_host' => 'example.com'];
        $provider = EventLoggingProviderFactory::createDefault($pdo, new FixedClock(), $logger)
            ->withRequestContext(new RequestContext(...array_values([...$request, ...$referrer])));

        $provider->auditTrail()->record('customer.view', 'admin', 1, 'customer', 2);
        $provider->securitySignals()->record('login_failed', 'WARNING', 'anonymous');
        $provider->behaviorTrace()->record('customer.update', 'admin');
        $provider->diagnosticsTelemetry()->record('db.slow_query', 'WARNING', 'system');
        $provider->deliveryOperations()->record('email', 'send', 'sent');

        $this->assertSame([], $logger->logs);
        $expected = [
            'audit_trail' => [...$request, ...$referrer],
            'security_signals' => $request,
            'behavior_trace' => $request,
            'diagnostics_telemetry' => $request,
            'delivery_operations' => array_slice($request, 0, 2),
        ];
        foreach ($expected as $table => $columns) {
            $statement = $pdo->query('SELECT ' . implode(', ', array_keys($columns)) . " FROM maa_event_logging_$table");
            $this->assertNotFalse($statement);
            $this->assertSame([$columns], $statement->fetchAll(PDO::FETCH_ASSOC), $table);
        }
    }

    public function testMetadataKeysAboveTheLimitOfMysqlAreReported(): void
    {
        $pdo = $this->connection();
        $logger = new SpyLogger();
        $policy = new class extends DeliveryOperationsDefaultPolicy {
            public function validateMetadataSize(string $json): bool
            {
                return true;
            }
        };
        $recorder = new DeliveryOperationsRecorder(new DeliveryOperationsWriterMysqlRepository($pdo), $this->clock(), $logger, $policy);

        $recorder->record('email', 'send', 'sent', metadata: [str_repeat('x', 65_535) => 1]);
        $this->assertSame([], $logger->logs);
        $recorder->record('email', 'send', 'sent', metadata: [str_repeat('x', 65_536) => 1]);
        $this->assertSame(['error'], array_column($logger->logs, 'level'));
    }

    public function testOversizedMultibyteTextIsStoredInsteadOfLosingTheEvent(): void
    {
        $logger = new SpyLogger();
        $this->recordAll($this->connection(), $logger, str_repeat('ع', 2000));

        $this->assertSame([], $logger->logs);
        foreach ($this->finders($this->connection()) as $domain => $find) {
            $this->assertSame(1, $find(null, null, null), $domain);
        }
    }

    public function testStorageFailureIsReportedWhenPdoOnlyReturnsFalse(): void
    {
        $pdo = $this->connection();
        foreach ($this->getTableNames() as $table) {
            $pdo->exec("DROP TABLE $table");
        }

        try {
            $silent = $this->connection();
            $silent->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_SILENT);
            $logger = new SpyLogger();

            try {
                $this->recordAuthoritative($silent);
                $this->fail('AuthoritativeAudit must fail closed.');
            } catch (AuthoritativeAuditStorageException $exception) {
                $this->assertInstanceOf(PDOException::class, $exception->getPrevious());
            }

            $this->recordFailOpen($silent, $logger);
            $this->assertSame(array_fill(0, 5, 'error'), array_column($logger->logs, 'level'));
            // The table is missing.
            $contexts = array_column($logger->logs, 'context');
            $this->assertSame(array_fill(0, 5, '42S02'), array_column($contexts, 'sqlstate'));
            $this->assertSame(array_fill(0, 5, 1146), array_column($contexts, 'driver_code'));
        } finally {
            $this->setUpSchema();
        }
    }

    public function testDeliveryMetadataFilterAcceptsKeysThatStartWithADigit(): void
    {
        $pdo = $this->connection();
        (new DeliveryOperationsRecorder(new DeliveryOperationsWriterMysqlRepository($pdo), new FixedClock()))
            ->record('email', 'send', 'sent', metadata: ['2fa' => ['1st' => 'sms']]);
        $repository = new DeliveryOperationsAdminQueryMysqlRepository($pdo);

        $this->assertSame(1, $repository->paginate(new DeliveryOperationsAdminQueryRequestDTO(metadataFilters: ['$.2fa.1st' => 'sms']))->filtered);
        $this->assertSame(0, $repository->paginate(new DeliveryOperationsAdminQueryRequestDTO(metadataFilters: ['$.2fa.1st' => 'app']))->filtered);
    }

    public function testDeliveryMetadataFilterValuesCompareExactly(): void
    {
        $pdo = $this->connection();
        (new DeliveryOperationsRecorder(new DeliveryOperationsWriterMysqlRepository($pdo), new FixedClock()))
            ->record('email', 'send', 'sent', metadata: ['plan' => 'Gold', 'mood' => 'x😀']);
        $repository = new DeliveryOperationsAdminQueryMysqlRepository($pdo);

        $this->assertSame(1, $repository->paginate(new DeliveryOperationsAdminQueryRequestDTO(metadataFilters: ['$.plan' => 'Gold']))->filtered);
        foreach (['gold', 'Góld', 'Gold '] as $value) {
            $this->assertSame(0, $repository->paginate(new DeliveryOperationsAdminQueryRequestDTO(metadataFilters: ['$.plan' => $value]))->filtered, $value);
        }
        $this->assertSame(0, $repository->paginate(new DeliveryOperationsAdminQueryRequestDTO(metadataFilters: ['$.mood' => 'x😁']))->filtered);
    }

    public function testTheCollationTreatsSomeDifferentCharactersAsEqual(): void
    {
        $pdo = $this->connection();
        (new DeliveryOperationsRecorder(new DeliveryOperationsWriterMysqlRepository($pdo), new FixedClock()))
            ->record('email', 'send', 'sent', provider: 'x😀');
        $repository = new DeliveryOperationsAdminQueryMysqlRepository($pdo);

        foreach (['x😁', 'ｘ😀', "x\u{200B}😀"] as $provider) {
            $this->assertSame(1, $repository->paginate(new DeliveryOperationsAdminQueryRequestDTO(provider: $provider))->filtered, $provider);
        }
        $this->assertSame(0, $repository->paginate(new DeliveryOperationsAdminQueryRequestDTO(provider: 'x'))->filtered);
    }

    public function testMetadataAndDurationThatDoNotFitTheirColumnsDoNotLoseTheEvent(): void
    {
        $pdo = $this->connection();
        $clock = $this->clock();
        $deepest = [];
        for ($level = 1; $level < 100; $level++) {
            $deepest = ['a' => $deepest];
        }
        $logger = new SpyLogger();
        foreach ([$deepest, ['a' => $deepest]] as $metadata) {
            (new AuditTrailRecorder(new AuditTrailWriterMysqlRepository($pdo), $clock, $logger))->record('view', 'USER', 1, 'doc', 1, metadata: $metadata);
            (new SecuritySignalsRecorder(new SecuritySignalsWriterMysqlRepository($pdo), $clock, $logger))->record('login', 'INFO', 'USER', 1, metadata: $metadata);
            (new BehaviorTraceRecorder(new BehaviorTraceWriterMysqlRepository($pdo), $clock, $logger))->record('update', 'USER', metadata: $metadata);
            (new DiagnosticsTelemetryRecorder(new DiagnosticsTelemetryWriterMysqlRepository($pdo), $clock, $logger))->record('boot', 'INFO', 'USER', metadata: $metadata, durationMs: 4_294_967_295);
            (new DeliveryOperationsRecorder(new DeliveryOperationsWriterMysqlRepository($pdo), $clock, $logger))->record('email', 'send', 'sent', metadata: $metadata);
        }

        $this->assertSame(array_fill(0, 5, 'warning'), array_column($logger->logs, 'level'));
        foreach (['audit_trail', 'security_signals', 'behavior_trace', 'diagnostics_telemetry', 'delivery_operations'] as $table) {
            $statement = $pdo->query("SELECT JSON_DEPTH(metadata) FROM maa_event_logging_$table ORDER BY id");
            $this->assertNotFalse($statement);
            $this->assertEquals([100, 2], $statement->fetchAll(PDO::FETCH_COLUMN), $table);
        }

        (new DiagnosticsTelemetryRecorder(new DiagnosticsTelemetryWriterMysqlRepository($pdo), $clock))->record('boot', 'INFO', 'USER', durationMs: 4_294_967_296);
        $events = (new DiagnosticsTelemetryQueryMysqlRepository($pdo))->find(new DiagnosticsTelemetryQueryDTO());
        $this->assertSame([null, 4_294_967_295, 4_294_967_295], array_column($events, 'durationMs'));
    }

    public function testStoresTheMetadataThatWasChecked(): void
    {
        $pdo = $this->connection();
        $clock = $this->clock();
        $logger = new SpyLogger();

        (new AuditTrailRecorder(new AuditTrailWriterMysqlRepository($pdo), $clock, $logger))->record('view', 'USER', 1, 'doc', 1, metadata: ['value' => new SingleUseMetadata(['id' => 5])]);
        (new SecuritySignalsRecorder(new SecuritySignalsWriterMysqlRepository($pdo), $clock, $logger))->record('login', 'INFO', 'USER', 1, metadata: ['value' => new SingleUseMetadata(['id' => 5])]);
        (new BehaviorTraceRecorder(new BehaviorTraceWriterMysqlRepository($pdo), $clock, $logger))->record('update', 'USER', metadata: ['value' => new SingleUseMetadata(['id' => 5])]);
        (new DiagnosticsTelemetryRecorder(new DiagnosticsTelemetryWriterMysqlRepository($pdo), $clock, $logger))->record('boot', 'INFO', 'USER', metadata: ['value' => new SingleUseMetadata(['id' => 5])]);
        (new DeliveryOperationsRecorder(new DeliveryOperationsWriterMysqlRepository($pdo), $clock, $logger))->record('email', 'send', 'sent', metadata: ['value' => new SingleUseMetadata(['id' => 5])]);

        $this->assertSame([], $logger->logs);
        foreach (['audit_trail', 'security_signals', 'behavior_trace', 'diagnostics_telemetry', 'delivery_operations'] as $table) {
            $statement = $pdo->query("SELECT metadata FROM maa_event_logging_$table");
            $this->assertNotFalse($statement);
            $this->assertSame(['{"value": {"id": 5}}'], $statement->fetchAll(PDO::FETCH_COLUMN), $table);
        }
    }

    public function testAttemptNumbersAndDatesThatDoNotFitTheirColumnsAreReported(): void
    {
        $logger = new SpyLogger();
        $recorder = new DeliveryOperationsRecorder(new DeliveryOperationsWriterMysqlRepository($this->connection()), $this->clock(), $logger);

        $recorder->record('email', 'send', 'sent', attemptNo: 4_294_967_295);
        $recorder->record('email', 'send', 'sent', scheduledAt: new DateTimeImmutable('0001-01-01T00:00:00+00:00'));
        $recorder->record('email', 'send', 'sent', scheduledAt: new DateTimeImmutable('9999-12-31T23:59:59+00:00'));
        $this->assertSame([], $logger->logs);

        $recorder->record('email', 'send', 'sent', attemptNo: 4_294_967_296);
        $recorder->record('email', 'send', 'sent', scheduledAt: new DateTimeImmutable('-0001-01-01T00:00:00+00:00'));
        $recorder->record('email', 'send', 'sent', scheduledAt: new DateTimeImmutable('9999-12-31T23:59:59-01:00'));
        $recorder->record('email', 'send', 'sent', scheduledAt: new DateTimeImmutable('0000-02-29T00:00:00+00:00'));
        $this->assertSame(['error', 'error', 'error', 'error'], array_column($logger->logs, 'level'));
        $this->assertCount(3, (new DeliveryOperationsQueryMysqlRepository($this->connection()))->find(new DeliveryOperationsQueryDTO()));
    }

    public function testMetadataKeepsTheShapeThatItsObjectsEncodeTo(): void
    {
        $pdo = $this->connection();
        // PHP gives a private property this name when an object returns `(array) $this`.
        $value = new SingleUseMetadata(["\0Host\0id" => 5, 'tags' => (object) ['0' => 'a'], 'options' => new stdClass()]);
        (new DeliveryOperationsRecorder(new DeliveryOperationsWriterMysqlRepository($pdo), $this->clock()))
            ->record('email', 'send', 'sent', metadata: ['value' => $value]);

        $statement = $pdo->query('SELECT metadata FROM maa_event_logging_delivery_operations');
        $this->assertNotFalse($statement);
        $this->assertSame('{"value": {"tags": {"0": "a"}, "options": {}, "\u0000Host\u0000id": 5}}', $statement->fetchColumn());
        $this->assertSame(1, (new DeliveryOperationsAdminQueryMysqlRepository($pdo))
            ->paginate(new DeliveryOperationsAdminQueryRequestDTO(metadataFilters: ['$.value.tags.0' => 'a']))->filtered);
    }

    /** @param Closure(): array<array-key, mixed> $create */
    #[DataProviderExternal(CyclicArrays::class, 'all')]
    public function testMetadataThatContainsItselfDoesNotLoseTheEvent(Closure $create): void
    {
        $pdo = $this->connection();
        $clock = $this->clock();
        $logger = new SpyLogger();

        (new AuditTrailRecorder(new AuditTrailWriterMysqlRepository($pdo), $clock, $logger))->record('view', 'USER', 1, 'doc', 1, metadata: ['tree' => $create()]);
        (new SecuritySignalsRecorder(new SecuritySignalsWriterMysqlRepository($pdo), $clock, $logger))->record('login', 'INFO', 'USER', 1, metadata: ['tree' => $create()]);
        (new BehaviorTraceRecorder(new BehaviorTraceWriterMysqlRepository($pdo), $clock, $logger))->record('update', 'USER', metadata: ['tree' => $create()]);
        (new DiagnosticsTelemetryRecorder(new DiagnosticsTelemetryWriterMysqlRepository($pdo), $clock, $logger))->record('boot', 'INFO', 'USER', metadata: ['tree' => $create()]);
        (new DeliveryOperationsRecorder(new DeliveryOperationsWriterMysqlRepository($pdo), $clock, $logger))->record('email', 'send', 'sent', metadata: ['tree' => $create()]);

        $this->assertSame(array_fill(0, 5, 'warning'), array_column($logger->logs, 'level'));
        foreach (['audit_trail', 'security_signals', 'behavior_trace', 'diagnostics_telemetry', 'delivery_operations'] as $table) {
            $statement = $pdo->query("SELECT JSON_KEYS(metadata) FROM maa_event_logging_$table");
            $this->assertNotFalse($statement);
            $this->assertSame(['["error"]'], $statement->fetchAll(PDO::FETCH_COLUMN), $table);
        }
    }

    public function testMetadataAboveTheValueLimitIsReportedWhateverThePolicyAllows(): void
    {
        $pdo = $this->connection();
        $logger = new SpyLogger();
        $policy = new class extends DeliveryOperationsDefaultPolicy {
            public function validateMetadataSize(string $json): bool
            {
                return true;
            }
        };
        $recorder = new DeliveryOperationsRecorder(new DeliveryOperationsWriterMysqlRepository($pdo), $this->clock(), $logger, $policy);

        $recorder->record('email', 'send', 'sent', metadata: array_fill(0, 50_000, ['x']));
        $this->assertSame([], $logger->logs);
        $recorder->record('email', 'send', 'sent', metadata: array_fill(0, 60_000, ['x']));
        $this->assertSame(['warning'], array_column($logger->logs, 'level'));

        $statement = $pdo->query('SELECT JSON_LENGTH(metadata) FROM maa_event_logging_delivery_operations ORDER BY id');
        $this->assertNotFalse($statement);
        $this->assertEquals([50_000, 1], $statement->fetchAll(PDO::FETCH_COLUMN));
    }

    public function testLimitsDoNotCountValuesInObjectsOrUnderASensitiveKey(): void
    {
        $pdo = $this->connection();
        $logger = new SpyLogger();
        $policy = new class extends DeliveryOperationsDefaultPolicy {
            public function validateMetadataSize(string $json): bool
            {
                return true;
            }
        };
        $recorder = new DeliveryOperationsRecorder(new DeliveryOperationsWriterMysqlRepository($pdo), $this->clock(), $logger, $policy);

        $recorder->record('email', 'send', 'sent', metadata: ['value' => (object) ['list' => range(1, 100_001)]]);
        $recorder->record('email', 'send', 'sent', metadata: ['token' => CyclicArrays::tree()]);
        $recorder->record('email', 'send', 'sent', metadata: ['otp' => '123456']);

        $this->assertSame([], $logger->logs);
        $statement = $pdo->query("SELECT COALESCE(JSON_LENGTH(metadata, '$.value.list'), metadata) FROM maa_event_logging_delivery_operations ORDER BY id");
        $this->assertNotFalse($statement);
        $this->assertSame(['100001', '{"token": "[redacted]"}', '{"otp": "[redacted]"}'], $statement->fetchAll(PDO::FETCH_COLUMN));
    }

    public function testAWriterStoresTheJsonTextItReceivesAndReportsInvalidText(): void
    {
        $pdo = $this->connection();
        $time = new DateTimeImmutable('2024-01-01');
        $writers = [
            'audit_trail' => static fn(string $json) => (new AuditTrailWriterMysqlRepository($pdo))->write(new AuditTrailRecordDTO('id', 'USER', '1', 'view', 'doc', '1', null, null, null, null, null, null, null, null, null, null, $json, $time)),
            'security_signals' => static fn(string $json) => (new SecuritySignalsWriterMysqlRepository($pdo))->write(new SecuritySignalRecordDTO('id', 'USER', '1', 'login', 'INFO', null, null, null, null, null, $json, $time)),
            'behavior_trace' => static fn(string $json) => (new BehaviorTraceWriterMysqlRepository($pdo))->write(new BehaviorTraceRecordDTO('id', 'update', null, null, 'USER', '1', null, null, null, null, null, $json, $time)),
            'diagnostics_telemetry' => static fn(string $json) => (new DiagnosticsTelemetryWriterMysqlRepository($pdo))->write(new DiagnosticsTelemetryRecordDTO('id', 'boot', 'INFO', 'USER', '1', null, null, null, null, null, null, $json, $time)),
            'delivery_operations' => static fn(string $json) => (new DeliveryOperationsWriterMysqlRepository($pdo))->write(new DeliveryOperationRecordDTO('id', 'email', 'send', null, null, null, null, 'sent', 0, null, null, null, null, null, null, null, null, $json, $time)),
        ];

        foreach ($writers as $table => $write) {
            try {
                $write('{"a":');
                $this->fail("Expected the storage exception of $table.");
            } catch (EventLoggingExceptionInterface $exception) {
                $this->assertInstanceOf(PDOException::class, $exception->getPrevious());
            }
            $write('{"a":{"0":1.5}}');
            $statement = $pdo->query("SELECT metadata FROM maa_event_logging_$table");
            $this->assertNotFalse($statement);
            $this->assertSame(['{"a": {"0": 1.5}}'], $statement->fetchAll(PDO::FETCH_COLUMN), $table);
        }
    }

    public function testErrorMessageSearchComparesOneCharacterAtATime(): void
    {
        $pdo = $this->connection();
        (new DeliveryOperationsRecorder(new DeliveryOperationsWriterMysqlRepository($pdo), $this->clock()))
            ->record('email', 'send', 'failed', provider: 'مُحمد', errorMessage: 'Café Straße x😀 مُحمد');
        $repository = new DeliveryOperationsAdminQueryMysqlRepository($pdo);

        $searches = ['CAFE' => 1, 'ｃａｆｅ' => 1, 'x😀' => 1, 'x😁' => 0, 'Strasse' => 0, "Ca\u{200B}f" => 0, "Cafe\u{0301}" => 0, 'مُحمد' => 1, 'محمد' => 0];
        foreach ($searches as $text => $found) {
            $this->assertSame($found, $repository->paginate(new DeliveryOperationsAdminQueryRequestDTO(errorMessageLike: $text))->filtered, $text);
        }
        $this->assertSame(1, $repository->paginate(new DeliveryOperationsAdminQueryRequestDTO(provider: 'محمد'))->filtered);
    }

    public function testATelemetryRowWithoutMetadataIsReturnedAsNull(): void
    {
        $this->connection()->exec("INSERT INTO maa_event_logging_diagnostics_telemetry (event_id, actor_type, event_key, severity, occurred_at) VALUES ('host', 'USER', 'boot', 'INFO', '2024-01-01')");

        $events = (new DiagnosticsTelemetryQueryMysqlRepository($this->connection()))->find(new DiagnosticsTelemetryQueryDTO());
        $this->assertSame([null], array_column($events, 'metadata'));
    }

    public function testMissingAndEmptyMetadataAreReturnedAsAnEmptyArray(): void
    {
        $pdo = $this->connection();
        $clock = $this->clock();
        foreach ([null, []] as $metadata) {
            (new AuditTrailRecorder(new AuditTrailWriterMysqlRepository($pdo), $clock))->record('view', 'USER', 1, 'doc', 1, metadata: $metadata);
            (new SecuritySignalsRecorder(new SecuritySignalsWriterMysqlRepository($pdo), $clock))->record('login', 'INFO', 'USER', 1, metadata: $metadata);
            (new BehaviorTraceRecorder(new BehaviorTraceWriterMysqlRepository($pdo), $clock))->record('update', 'USER', metadata: $metadata);
            (new DiagnosticsTelemetryRecorder(new DiagnosticsTelemetryWriterMysqlRepository($pdo), $clock))->record('boot', 'INFO', 'USER', metadata: $metadata);
            (new DeliveryOperationsRecorder(new DeliveryOperationsWriterMysqlRepository($pdo), $clock))->record('email', 'send', 'sent', metadata: $metadata);
        }

        $stored = [
            'AuditTrail' => (new AuditTrailQueryMysqlRepository($pdo))->find(new AuditTrailQueryDTO()),
            'SecuritySignals' => (new SecuritySignalsQueryMysqlRepository($pdo))->find(new SecuritySignalsQueryDTO()),
            'BehaviorTrace' => (new BehaviorTraceQueryMysqlRepository($pdo))->find(new BehaviorTraceQueryDTO()),
            'DiagnosticsTelemetry' => (new DiagnosticsTelemetryQueryMysqlRepository($pdo))->find(new DiagnosticsTelemetryQueryDTO()),
            'DeliveryOperations' => (new DeliveryOperationsQueryMysqlRepository($pdo))->find(new DeliveryOperationsQueryDTO()),
        ];
        foreach ($stored as $domain => $events) {
            $this->assertSame([[], []], array_column($events, 'metadata'), $domain);
        }

        foreach (['audit_trail' => '[]', 'security_signals' => '[]', 'behavior_trace' => '{}', 'diagnostics_telemetry' => '{}', 'delivery_operations' => '{}'] as $table => $stored) {
            $statement = $pdo->query("SELECT DISTINCT metadata FROM maa_event_logging_$table");
            $this->assertNotFalse($statement);
            $this->assertSame([$stored], $statement->fetchAll(PDO::FETCH_COLUMN), $table);
        }
    }

    private function recordAll(PDO $pdo, ?SpyLogger $logger, string $text = 'text'): void
    {
        $this->recordAuthoritative($pdo);
        $this->recordFailOpen($pdo, $logger, $text);
    }

    private function recordAuthoritative(PDO $pdo): void
    {
        (new AuthoritativeAuditRecorder(new AuthoritativeAuditOutboxWriterMysqlRepository($pdo), $this->clock()))
            ->record('update', 'HIGH', 'ADMIN', 1, 'doc', 1, ['field' => 'x'], 'corr');
    }

    private function recordFailOpen(PDO $pdo, ?SpyLogger $logger, string $text = 'text'): void
    {
        $clock = $this->clock();
        (new AuditTrailRecorder(new AuditTrailWriterMysqlRepository($pdo), $clock, $logger))
            ->record($text, 'USER', 1, $text, 1, $text, 1, ['a' => 1], $text, $text, $text, $text, $text, $text, $text, $text);
        (new SecuritySignalsRecorder(new SecuritySignalsWriterMysqlRepository($pdo), $clock, $logger))
            ->record($text, 'WARNING', 'USER', 1, metadata: ['a' => 1], correlationId: $text, requestId: $text, routeName: $text, ipAddress: $text, userAgent: $text);
        (new BehaviorTraceRecorder(new BehaviorTraceWriterMysqlRepository($pdo), $clock, $logger))
            ->record($text, 'USER', 1, $text, 1, ['a' => 1], $text, $text, $text, $text, $text);
        (new DiagnosticsTelemetryRecorder(new DiagnosticsTelemetryWriterMysqlRepository($pdo), $clock, $logger))
            ->record($text, 'INFO', 'USER', 1, correlationId: $text, requestId: $text, routeName: $text, ipAddress: $text, userAgent: $text);
        (new DeliveryOperationsRecorder(new DeliveryOperationsWriterMysqlRepository($pdo), $clock, $logger))
            ->record($text, $text, $text, actorType: $text, targetType: $text, correlationId: $text, requestId: $text, provider: $text, providerMessageId: $text, errorCode: $text, errorMessage: str_repeat($text, 20));
    }

    /** @return array<string, Closure(?DateTimeImmutable, ?DateTimeImmutable, ?int): int> */
    private function finders(PDO $pdo): array
    {
        return [
            'AuditTrail' => static fn(?DateTimeImmutable $at, ?DateTimeImmutable $cursorAt, ?int $id): int => count((new AuditTrailQueryMysqlRepository($pdo))->find(new AuditTrailQueryDTO(after: $at, before: $at, cursorOccurredAt: $cursorAt, cursorId: $id, limit: -5))),
            'BehaviorTrace' => static fn(?DateTimeImmutable $at, ?DateTimeImmutable $cursorAt, ?int $id): int => count((new BehaviorTraceQueryMysqlRepository($pdo))->find(new BehaviorTraceQueryDTO(after: $at, before: $at, cursorOccurredAt: $cursorAt, cursorId: $id, limit: -5))),
            'DeliveryOperations' => static fn(?DateTimeImmutable $at, ?DateTimeImmutable $cursorAt, ?int $id): int => count((new DeliveryOperationsQueryMysqlRepository($pdo))->find(new DeliveryOperationsQueryDTO(after: $at, before: $at, cursorOccurredAt: $cursorAt, cursorId: $id, limit: -5))),
            'DiagnosticsTelemetry' => static fn(?DateTimeImmutable $at, ?DateTimeImmutable $cursorAt, ?int $id): int => count((new DiagnosticsTelemetryQueryMysqlRepository($pdo))->find(new DiagnosticsTelemetryQueryDTO(after: $at, before: $at, cursorOccurredAt: $cursorAt, cursorId: $id, limit: -5))),
            'SecuritySignals' => static fn(?DateTimeImmutable $at, ?DateTimeImmutable $cursorAt, ?int $id): int => count((new SecuritySignalsQueryMysqlRepository($pdo))->find(new SecuritySignalsQueryDTO(after: $at, before: $at, cursorOccurredAt: $cursorAt, cursorId: $id, limit: -5))),
        ];
    }

    private function clock(): FixedClock
    {
        return new FixedClock(new DateTimeImmutable(self::LOCAL_TIME));
    }

    private function connection(): PDO
    {
        if ($this->pdo === null) {
            $this->fail('The integration connection is missing.');
        }

        return $this->pdo;
    }
}
