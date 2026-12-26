<?php

declare(strict_types=1);

require __DIR__ . '/consumer.php';
require __DIR__ . '/HarnessLogger.php';
require __DIR__ . '/HarnessContainer.php';

use Maatify\EventLogging\Adapter\EventLoggingBindings;
use Maatify\EventLogging\AuditTrail\Criteria\AuditTrailAdminQueryRequestDTO;
use Maatify\EventLogging\AuditTrail\Criteria\AuditTrailQueryDTO;
use Maatify\EventLogging\AuthoritativeAudit\Criteria\AuthoritativeAuditAdminQueryRequestDTO;
use Maatify\EventLogging\AuthoritativeAudit\Exception\AuthoritativeAuditStorageException;
use Maatify\EventLogging\AuthoritativeAudit\Factory\AuthoritativeAuditFactory;
use Maatify\EventLogging\AuthoritativeAudit\Service\AuthoritativeAuditOutboxWorker;
use Maatify\EventLogging\BehaviorTrace\Criteria\BehaviorTraceQueryDTO;
use Maatify\EventLogging\DeliveryOperations\Command\RecordDeliveryOperationCommand;
use Maatify\EventLogging\DeliveryOperations\Criteria\DeliveryOperationsQueryDTO;
use Maatify\EventLogging\DeliveryOperations\DTO\DeliveryOperationsViewDTO;
use Maatify\EventLogging\DeliveryOperations\Enum\DeliveryChannelEnum;
use Maatify\EventLogging\DeliveryOperations\Enum\DeliveryOperationTypeEnum;
use Maatify\EventLogging\DeliveryOperations\Enum\DeliveryStatusEnum;
use Maatify\EventLogging\DeliveryOperations\Factory\DeliveryOperationsFactory;
use Maatify\EventLogging\DeliveryOperations\Repository\Mysql\DeliveryOperationsQueryMysqlRepository;
use Maatify\EventLogging\DiagnosticsTelemetry\Criteria\DiagnosticsTelemetryQueryDTO;
use Maatify\EventLogging\Facade\EventLoggingProvider;
use Maatify\EventLogging\Facade\EventReadingProvider;
use Maatify\EventLogging\Factory\EventLoggingProviderFactory;
use Maatify\EventLogging\SecuritySignals\Criteria\SecuritySignalsQueryDTO;
use Maatify\EventLogging\Tests\ConsumerVerificationHarness\HarnessContainer;
use Maatify\EventLogging\Tests\ConsumerVerificationHarness\HarnessLogger;
use Maatify\SharedCommon\Contracts\ClockInterface;
use Maatify\SharedCommon\Infrastructure\SystemClock;
use Psr\Log\LoggerInterface;

function harnessRecordAll(EventLoggingProvider $provider, string $requestId, bool $authoritative = true): void
{
    if ($authoritative) {
        $provider->authoritativeAudit()->record('role.assign', 'HIGH', 'ADMIN', 1, 'user', 7, ['role' => 'editor'], $requestId);
    }
    $provider->auditTrail()->record('report.export', 'USER', 7, 'report', 3, metadata: ['run' => $requestId], requestId: $requestId);
    $provider->securitySignals()->record('login.failed', 'WARNING', 'USER', 7, metadata: ['run' => $requestId], requestId: $requestId);
    $provider->behaviorTrace()->record('profile.update', 'USER', 7, 'profile', 7, ['run' => $requestId], requestId: $requestId);
    $provider->diagnosticsTelemetry()->record('cache.miss', 'INFO', 'SYSTEM', null, ['run' => $requestId], requestId: $requestId, durationMs: 12);
    $provider->deliveryOperations()->record('email', 'notification', 'queued', metadata: ['run' => $requestId], requestId: $requestId, provider: 'smtp');
}

/** One domain through its own factory and command: every value the host sent comes back in the documented DTO. */
function harnessVerifyDeliveryOperations(PDO $pdo, ClockInterface $clock, string $run): void
{
    $requestId = "consumer-harness-{$run}-" . bin2hex(random_bytes(8));
    DeliveryOperationsFactory::create($pdo, $clock)->recordCommand(new RecordDeliveryOperationCommand(
        channel: DeliveryChannelEnum::EMAIL,
        operationType: DeliveryOperationTypeEnum::NOTIFICATION,
        status: DeliveryStatusEnum::QUEUED,
        actorType: 'SYSTEM',
        targetType: 'consumer',
        metadata: ['consumer' => 'verification-harness', 'run' => $run],
        requestId: $requestId,
        provider: 'consumer-harness',
    ));

    $results = (new DeliveryOperationsQueryMysqlRepository($pdo))->find(new DeliveryOperationsQueryDTO(requestId: $requestId));
    harnessExpect([DeliveryOperationsViewDTO::class], array_map(get_class(...), $results), 'DeliveryOperations results');

    $metadata = $results[0]->metadata ?? [];
    ksort($metadata);
    harnessExpect([
        'channel' => DeliveryChannelEnum::EMAIL->value,
        'operationType' => DeliveryOperationTypeEnum::NOTIFICATION->value,
        'status' => DeliveryStatusEnum::QUEUED->value,
        'actorType' => 'SYSTEM',
        'targetType' => 'consumer',
        'requestId' => $requestId,
        'provider' => 'consumer-harness',
        'metadata' => ['consumer' => 'verification-harness', 'run' => $run],
    ], [
        'channel' => $results[0]->channel,
        'operationType' => $results[0]->operationType,
        'status' => $results[0]->status,
        'actorType' => $results[0]->actorType,
        'targetType' => $results[0]->targetType,
        'requestId' => $results[0]->requestId,
        'provider' => $results[0]->provider,
        'metadata' => $metadata,
    ], 'DeliveryOperations values');
}

/**
 * The host owns the transaction: the audit row is stored or discarded with the host's own change.
 *
 * A second connection reads the result, so only committed rows count.
 */
function harnessVerifyAuditTransaction(PDO $pdo, EventLoggingProvider $provider): void
{
    $observer = harnessPdo();
    $count = static function (PDO $connection, string $key): array {
        $counts = [];
        foreach (['consumer_changes' => 'id', 'maa_event_logging_authoritative_audit_outbox' => 'correlation_id'] as $table => $column) {
            $statement = $connection->prepare("SELECT COUNT(*) FROM {$table} WHERE {$column} = ?");
            $statement->execute([$key]);
            $counts[] = (int) $statement->fetchColumn();
        }

        return $counts;
    };
    $change = static function (string $key) use ($pdo, $provider): void {
        $pdo->beginTransaction();
        $pdo->prepare('INSERT INTO consumer_changes (id) VALUES (?)')->execute([$key]);
        $provider->authoritativeAudit()->record('role.assign', 'HIGH', 'ADMIN', 1, 'user', 7, ['role' => 'editor'], $key);
    };

    $key = 'rollback-' . bin2hex(random_bytes(8));
    $change($key);
    harnessExpect(true, $pdo->inTransaction(), 'open host transaction after recording');
    harnessExpect([1, 1], $count($pdo, $key), 'rows inside the host transaction');
    harnessExpect([0, 0], $count($observer, $key), 'rows visible before the host commits');
    $pdo->rollBack();
    harnessExpect([0, 0], $count($observer, $key), 'rows after the host rolls back');

    $key = 'commit-' . bin2hex(random_bytes(8));
    $change($key);
    harnessExpect(true, $pdo->inTransaction(), 'open host transaction before the commit');
    $pdo->commit();
    harnessExpect([1, 1], $count($observer, $key), 'rows after the host commits');

    // A failed audit write leaves the transaction open for the host, which can still undo its own change.
    $key = 'failure-' . bin2hex(random_bytes(8));
    $pdo->exec('RENAME TABLE maa_event_logging_authoritative_audit_outbox TO consumer_hidden_outbox');
    try {
        $change($key);
        throw new RuntimeException('AuthoritativeAudit reported success without its table.');
    } catch (AuthoritativeAuditStorageException) {
        harnessExpect(true, $pdo->inTransaction(), 'open host transaction after a failed audit write');
        $pdo->rollBack();
    } finally {
        $pdo->exec('RENAME TABLE consumer_hidden_outbox TO maa_event_logging_authoritative_audit_outbox');
    }
    harnessExpect([0, 0], $count($observer, $key), 'rows after a failed audit write');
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
        PDO::class => static fn(): PDO => $pdo,
        ClockInterface::class => static fn(): ClockInterface => $clock,
        LoggerInterface::class => static fn(): LoggerInterface => $logger,
        ...EventLoggingBindings::definitions(),
    ]);

    harnessVerifyDeliveryOperations($pdo, $clock, $run);
    $pdo->exec('CREATE TABLE consumer_changes (id VARCHAR(100) PRIMARY KEY) ENGINE=InnoDB');

    // Both public entry points record every domain, and the host reads each event back.
    foreach ([
        'factory' => [EventLoggingProviderFactory::createDefault($pdo, $clock, $logger), EventLoggingProviderFactory::createReader($pdo), AuthoritativeAuditFactory::createOutboxWorker($pdo, $clock)],
        'bindings' => [$container->get(EventLoggingProvider::class), $container->get(EventReadingProvider::class), $container->get(AuthoritativeAuditOutboxWorker::class)],
    ] as $entryPoint => [$provider, $readers, $worker]) {
        $requestId = "consumer-{$run}-{$entryPoint}-" . bin2hex(random_bytes(6));
        harnessRecordAll($provider, $requestId);

        $found = [
            'AuditTrail' => array_map(
                static fn($row): array => [$row->eventKey, $row->metadata],
                $readers->auditTrail()->find(new AuditTrailQueryDTO(requestId: $requestId)),
            ),
            'SecuritySignals' => array_map(
                static fn($row): array => [$row->signalType, $row->metadata],
                $readers->securitySignals()->find(new SecuritySignalsQueryDTO(requestId: $requestId)),
            ),
            'BehaviorTrace' => array_map(
                static fn($row): array => [$row->action, $row->metadata],
                $readers->behaviorTrace()->find(new BehaviorTraceQueryDTO(requestId: $requestId)),
            ),
            'DiagnosticsTelemetry' => array_map(
                static fn($row): array => [$row->eventKey, $row->metadata],
                $readers->diagnosticsTelemetry()->find(new DiagnosticsTelemetryQueryDTO(requestId: $requestId)),
            ),
            'DeliveryOperations' => array_map(
                static fn($row): array => [$row->operationType, $row->metadata],
                $readers->deliveryOperations()->find(new DeliveryOperationsQueryDTO(requestId: $requestId)),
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

        // AuthoritativeAudit writes to an outbox. Its event is readable when the worker has copied it.
        $statement = $pdo->prepare('SELECT action FROM maa_event_logging_authoritative_audit_outbox WHERE correlation_id = ?');
        $statement->execute([$requestId]);
        harnessExpect(['role.assign'], $statement->fetchAll(PDO::FETCH_COLUMN), "authoritative outbox rows from the {$entryPoint}");
        $request = new AuthoritativeAuditAdminQueryRequestDTO(correlationId: $requestId);
        harnessExpect(0, $readers->authoritativeAudit()->paginate($request)->filtered, "authoritative events before the worker of the {$entryPoint}");
        $result = $worker->run();
        harnessExpect([1, 0, 0], [$result->copied, $result->failed, $result->status->pending], "result of the worker of the {$entryPoint}");
        harnessExpect(
            [['role.assign', 'HIGH', ['role' => 'editor']]],
            array_map(static fn($row): array => [$row->action, $row->riskLevel, $row->changes], $readers->authoritativeAudit()->paginate($request)->items),
            "authoritative events read back through the {$entryPoint}",
        );
        harnessVerifyAuditTransaction($pdo, $provider);
        // Only the event of the committed transaction is left. The events that were rolled back never reach the worker.
        harnessExpect([1, 0], [$worker->run()->copied, $worker->run()->copied], "events of the host transactions copied by the {$entryPoint}");
    }

    $page = $container->get(EventReadingProvider::class)->auditTrail()->paginate(new AuditTrailAdminQueryRequestDTO(page: 1, perPage: 1));
    harnessExpect([1, 2, 2, true], [count($page->items), $page->total, $page->totalPages, $page->hasNext], 'admin page');
    harnessExpect(0, $logger->errors, 'fallback logger use while storage works');

    // With no storage, AuthoritativeAudit fails closed and the other five domains report to the host logger.
    harnessDropSchema($pdo);
    $provider = $container->get(EventLoggingProvider::class);
    try {
        $provider->authoritativeAudit()->record('role.assign', 'HIGH', 'ADMIN', 1, 'user', 7, [], 'consumer-failure');
        throw new RuntimeException('AuthoritativeAudit reported success without storage.');
    } catch (AuthoritativeAuditStorageException) {
        // Expected: the host sees the failure.
    }
    harnessRecordAll($provider, 'consumer-failure', false);
    harnessExpect(5, $logger->errors, 'fallback logger calls without storage');

    echo "Consumer Verification Harness passed for clean run {$run}: six domains, two entry points, host transactions.\n";
} finally {
    $pdo->exec('DROP TABLE IF EXISTS consumer_changes');
    harnessDropSchema($pdo);
}
