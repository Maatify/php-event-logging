<?php

declare(strict_types=1);

require __DIR__ . '/consumer.php';

use Maatify\EventLogging\Adapter\EventLoggingBindings;
use Maatify\EventLogging\AuditTrail\Criteria\AuditTrailAdminQueryRequestDTO;
use Maatify\EventLogging\AuditTrail\Criteria\AuditTrailQueryDTO;
use Maatify\EventLogging\AuditTrail\Repository\AuditTrailQueryInterface;
use Maatify\EventLogging\AuditTrail\Repository\Mysql\AuditTrailAdminQueryMysqlRepository;
use Maatify\EventLogging\AuthoritativeAudit\Exception\AuthoritativeAuditStorageException;
use Maatify\EventLogging\BehaviorTrace\Criteria\BehaviorTraceQueryDTO;
use Maatify\EventLogging\BehaviorTrace\Repository\BehaviorTraceQueryInterface;
use Maatify\EventLogging\DeliveryOperations\Criteria\DeliveryOperationsQueryDTO;
use Maatify\EventLogging\DeliveryOperations\Repository\DeliveryOperationsQueryInterface;
use Maatify\EventLogging\DiagnosticsTelemetry\Criteria\DiagnosticsTelemetryQueryDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\Repository\DiagnosticsTelemetryQueryInterface;
use Maatify\EventLogging\Facade\EventLoggingProvider;
use Maatify\EventLogging\Factory\EventLoggingProviderFactory;
use Maatify\EventLogging\SecuritySignals\Criteria\SecuritySignalsQueryDTO;
use Maatify\EventLogging\SecuritySignals\Repository\SecuritySignalsQueryInterface;
use Maatify\SharedCommon\Contracts\ClockInterface;
use Maatify\SharedCommon\Infrastructure\SystemClock;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;

/** The host's fallback logger. */
final class HarnessLogger extends AbstractLogger
{
    public int $errors = 0;

    /** @param array<mixed> $context */
    public function log($level, string|\Stringable $message, array $context = []): void
    {
        $this->errors++;
    }
}

/** The host's container: the package definitions only need get() and has(). */
final class HarnessContainer
{
    /** @var array<string, object> */
    private array $instances = [];

    /** @param array<string, callable(mixed): object> $definitions */
    public function __construct(private readonly array $definitions)
    {
    }

    /**
     * @template T of object
     * @param class-string<T> $id
     * @return T
     */
    public function get(string $id): object
    {
        $service = $this->instances[$id] ??= ($this->definitions[$id] ?? throw new LogicException("No definition for {$id}"))($this);
        if (! $service instanceof $id) {
            throw new LogicException("The definition of {$id} returned another type.");
        }

        return $service;
    }

    public function has(string $id): bool
    {
        return isset($this->definitions[$id]);
    }
}

function harnessRecordAll(EventLoggingProvider $provider, string $requestId, bool $authoritative = true): void
{
    if ($authoritative) {
        $provider->authoritativeAudit()->record('role.assign', 'user', 7, 'HIGH', 'ADMIN', 1, ['role' => 'editor'], $requestId);
    }
    $provider->auditTrail()->record('report.export', 'USER', 7, 'report', 3, metadata: ['run' => $requestId], requestId: $requestId);
    $provider->securitySignals()->record('login.failed', 'WARNING', 'USER', 7, metadata: ['run' => $requestId], requestId: $requestId);
    $provider->behaviorTrace()->record('profile.update', 'USER', 7, 'profile', 7, requestId: $requestId, metadata: ['run' => $requestId]);
    $provider->diagnosticsTelemetry()->record('cache.miss', 'INFO', 'SYSTEM', null, requestId: $requestId, durationMs: 12, metadata: ['run' => $requestId]);
    $provider->deliveryOperations()->record('email', 'notification', 'queued', requestId: $requestId, provider: 'smtp', metadata: ['run' => $requestId]);
}

$run = harnessEnvironment('EVENT_LOGGING_HARNESS_RUN');

$packageFile = (new ReflectionClass(EventLoggingProviderFactory::class))->getFileName();
if ($packageFile === false || ! str_contains(str_replace('\\', '/', $packageFile), '/vendor/maatify/php-event-logging/')) {
    throw new RuntimeException('Consumer harness did not load the package through its installed production dependency.');
}
if (class_exists('Maatify\\EventLogging\\Tests\\Integration\\Support\\MysqlIntegrationTestCase')) {
    throw new RuntimeException('Consumer harness must not load the package test namespace.');
}

$pdo = harnessPdo();
harnessInstallSchema($pdo);

try {
    $logger = new HarnessLogger();
    $clock = new SystemClock(new DateTimeZone('UTC'));
    $container = new HarnessContainer([
        PDO::class => static fn (): PDO => $pdo,
        ClockInterface::class => static fn (): ClockInterface => $clock,
        LoggerInterface::class => static fn (): LoggerInterface => $logger,
        ...EventLoggingBindings::definitions(),
    ]);

    // Both public entry points record every domain, and the host reads each event back.
    foreach ([
        'factory' => EventLoggingProviderFactory::createDefault($pdo, $clock, $logger),
        'bindings' => $container->get(EventLoggingProvider::class),
    ] as $entryPoint => $provider) {
        $requestId = "consumer-{$run}-{$entryPoint}-" . bin2hex(random_bytes(6));
        harnessRecordAll($provider, $requestId);

        $found = [
            'AuditTrail' => array_map(
                static fn ($row): array => [$row->eventKey, $row->metadata],
                $container->get(AuditTrailQueryInterface::class)->find(new AuditTrailQueryDTO(requestId: $requestId))
            ),
            'SecuritySignals' => array_map(
                static fn ($row): array => [$row->signalType, $row->metadata],
                $container->get(SecuritySignalsQueryInterface::class)->find(new SecuritySignalsQueryDTO(requestId: $requestId))
            ),
            'BehaviorTrace' => array_map(
                static fn ($row): array => [$row->action, $row->metadata],
                $container->get(BehaviorTraceQueryInterface::class)->find(new BehaviorTraceQueryDTO(requestId: $requestId))
            ),
            'DiagnosticsTelemetry' => array_map(
                static fn ($row): array => [$row->eventKey, $row->metadata],
                $container->get(DiagnosticsTelemetryQueryInterface::class)->find(new DiagnosticsTelemetryQueryDTO(requestId: $requestId))
            ),
            'DeliveryOperations' => array_map(
                static fn ($row): array => [$row->operationType, $row->metadata],
                $container->get(DeliveryOperationsQueryInterface::class)->find(new DeliveryOperationsQueryDTO(requestId: $requestId))
            ),
        ];
        $metadata = ['run' => $requestId];
        harnessExpect([
            'AuditTrail' => [['report.export', $metadata]],
            'SecuritySignals' => [['login.failed', $metadata]],
            'BehaviorTrace' => [['profile.update', $metadata]],
            'DiagnosticsTelemetry' => [['cache.miss', $metadata]],
            'DeliveryOperations' => [['notification', $metadata]],
        ], $found, "events read back through the {$entryPoint}");

        // AuthoritativeAudit writes an outbox that the host materializes, so its row is checked in storage.
        $statement = $pdo->prepare('SELECT action FROM maa_event_logging_authoritative_audit_outbox WHERE correlation_id = ?');
        $statement->execute([$requestId]);
        harnessExpect(['role.assign'], $statement->fetchAll(PDO::FETCH_COLUMN), "authoritative outbox rows from the {$entryPoint}");
    }

    $page = (new AuditTrailAdminQueryMysqlRepository($pdo))->paginate(new AuditTrailAdminQueryRequestDTO(page: 1, perPage: 1));
    harnessExpect([1, 2, 2, true], [count($page->items), $page->total, $page->totalPages, $page->hasNext], 'admin page');
    harnessExpect(0, $logger->errors, 'fallback logger use while storage works');

    // With no storage, AuthoritativeAudit fails closed and the other five domains report to the host logger.
    harnessDropSchema($pdo);
    $provider = $container->get(EventLoggingProvider::class);
    try {
        $provider->authoritativeAudit()->record('role.assign', 'user', 7, 'HIGH', 'ADMIN', 1, [], 'consumer-failure');
        throw new RuntimeException('AuthoritativeAudit reported success without storage.');
    } catch (AuthoritativeAuditStorageException) {
        // Expected: the host sees the failure.
    }
    harnessRecordAll($provider, 'consumer-failure', false);
    harnessExpect(5, $logger->errors, 'fallback logger calls without storage');

    echo "Consumer Verification Harness passed for clean run {$run}: six domains through two entry points.\n";
} finally {
    harnessDropSchema($pdo);
}
