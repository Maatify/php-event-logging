<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Integration\AuthoritativeAudit;

use Closure;
use DateTimeImmutable;
use Maatify\EventLogging\AuthoritativeAudit\Criteria\AuthoritativeAuditAdminQueryRequestDTO;
use Maatify\EventLogging\AuthoritativeAudit\Criteria\AuthoritativeAuditQueryDTO;
use Maatify\EventLogging\AuthoritativeAudit\DTO\AuthoritativeAuditViewDTO;
use Maatify\EventLogging\AuthoritativeAudit\Exception\AuthoritativeAuditStorageException;
use Maatify\EventLogging\AuthoritativeAudit\Factory\AuthoritativeAuditFactory;
use Maatify\EventLogging\AuthoritativeAudit\Repository\Mysql\AuthoritativeAuditOutboxQueueMysqlRepository;
use Maatify\EventLogging\AuthoritativeAudit\Service\AuthoritativeAuditOutboxWorker;
use Maatify\EventLogging\Exception\RowHydrationException;
use Maatify\EventLogging\Tests\Integration\Support\MysqlIntegrationTestCase;
use Maatify\EventLogging\Tests\Integration\Support\MysqlTestDatabase;
use Maatify\EventLogging\Tests\Support\FixedClock;
use PDO;
use Pdo\Mysql;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;

/** Runs the outbox worker against real MySQL. */
#[CoversClass(AuthoritativeAuditOutboxWorker::class)]
#[CoversClass(AuthoritativeAuditOutboxQueueMysqlRepository::class)]
final class AuthoritativeAuditOutboxWorkerTest extends MysqlIntegrationTestCase
{
    private const string OUTBOX = 'maa_event_logging_authoritative_audit_outbox';
    private const string PENDING = 'maa_event_logging_authoritative_audit_pending';
    private const string LOG = 'maa_event_logging_authoritative_audit_log';
    private const string TIME = '2030-01-01T10:00:00.123456+00:00';

    protected function getDomainSchemaFile(): string
    {
        return 'schema/schema.maa_event_logging_authoritative_audit.sql';
    }

    /** @return array<int, string> */
    protected function getTableNames(): array
    {
        return [self::OUTBOX, self::PENDING, self::LOG];
    }

    /** @param Closure(): array{PDO, PDO|null} $connect */
    #[DataProvider('connections')]
    public function testARecordedEventBecomesReadable(Closure $connect): void
    {
        [$pdo, $logPdo] = $connect();
        $payload = ['name' => 'أحمد 🙂', 'price' => 10.5, 'nested' => ['list' => [1, null, true]], 'empty' => []];
        $this->record('role.assign', $payload);
        $this->record('role.remove', [], null);
        $outbox = $this->rows(self::OUTBOX);

        $result = AuthoritativeAuditFactory::createOutboxWorker($pdo, $this->clock(), $logPdo)->run();

        $this->assertSame([2, 0, 0, 0, null], [
            $result->copied, $result->failed, $result->status->pending, $result->status->setAside, $result->status->oldestPendingSeconds,
        ]);
        $this->assertSame($outbox, $this->rows(self::OUTBOX));
        $this->assertSame([], $this->rows(self::PENDING));

        $events = [...AuthoritativeAuditFactory::createReader($this->connection())->read()];
        $this->assertCount(2, $events);
        $this->assertEquals([
            'id' => $events[0]->id,
            'eventId' => $outbox[0]['event_id'],
            'actorType' => 'ADMIN',
            'actorId' => 'admin-1',
            'action' => 'role.assign',
            'targetType' => 'user',
            'targetId' => '7',
            'riskLevel' => 'HIGH',
            'ipAddress' => null,
            'userAgent' => null,
            'correlationId' => 'correlation',
            'changes' => $payload,
            'occurredAt' => new DateTimeImmutable(self::TIME),
        ], get_object_vars($events[0]));
        $this->assertSame([$outbox[1]['event_id'], 'role.remove', null, []], [
            $events[1]->eventId, $events[1]->action, $events[1]->targetId, $events[1]->changes,
        ]);
    }

    /** @return iterable<string, array{Closure(): array{PDO, PDO|null}}> */
    public static function connections(): iterable
    {
        yield 'one connection' => [static fn(): array => [MysqlTestDatabase::connect(), null]];
        yield 'emulated statements' => [static fn(): array => [MysqlTestDatabase::connect([PDO::ATTR_EMULATE_PREPARES => true]), null]];
        yield 'silent and unbuffered' => [static fn(): array => [
            MysqlTestDatabase::connect([PDO::ATTR_ERRMODE => PDO::ERRMODE_SILENT, Mysql::ATTR_USE_BUFFERED_QUERY => false]), null,
        ]];
        yield 'values as text' => [static fn(): array => [MysqlTestDatabase::connect([PDO::ATTR_STRINGIFY_FETCHES => true]), null]];
        yield 'own connection for the log' => [static fn(): array => [MysqlTestDatabase::connect(), MysqlTestDatabase::connect()]];
    }

    public function testOnlyCommittedEventsAreCopiedInTheOrderOfRecording(): void
    {
        $this->record('first');
        $host = MysqlTestDatabase::connect();
        $host->beginTransaction();
        AuthoritativeAuditFactory::create($host, $this->clock())->record('late', 'LOW', 'ADMIN', 1, 'user', 7, [], 'correlation');
        $this->record('third');
        $worker = $this->worker();

        $this->assertSame(1, $worker->run(1)->copied);
        $this->assertSame(['first'], $this->copiedActions());
        $worker->run();
        $this->assertSame(['first', 'third'], $this->copiedActions());
        $host->commit();
        $worker->run();
        $this->assertSame(['first', 'third', 'late'], $this->copiedActions());

        $host->beginTransaction();
        AuthoritativeAuditFactory::create($host, $this->clock())->record('undone', 'LOW', 'ADMIN', 1, 'user', 7, [], 'correlation');
        $host->rollBack();
        $this->assertSame([], $this->rows(self::PENDING));
    }

    public function testManyEventsKeepTheirOrderAndARetriedEventTakesItsPlaceAgain(): void
    {
        // With only a few rows, MySQL returns them in this order even when the query does not ask for it.
        $actions = array_map(static fn(int $number): string => "action-$number", range(1, 40));
        foreach ($actions as $action) {
            $this->record($action);
        }
        $this->connection()->exec('UPDATE ' . self::PENDING . " SET attempts = 10, set_aside_at = created_at ORDER BY id LIMIT 5");
        $this->assertSame(5, $this->worker()->retrySetAside());

        $this->assertSame(40, $this->worker()->run()->copied);

        $this->assertSame($actions, $this->copiedActions());
    }

    public function testAnEventThatTheLogAlreadyHasIsNotCopiedTwice(): void
    {
        $this->record('role.assign');
        $pending = $this->rows(self::PENDING)[0];
        $this->worker()->run();
        $log = $this->rows(self::LOG);

        foreach ([null, MysqlTestDatabase::connect()] as $logPdo) {
            $this->connection()->prepare('INSERT INTO ' . self::PENDING . ' (event_id, created_at) VALUES (?, ?)')
                ->execute([$pending['event_id'], $pending['created_at']]);

            $this->assertSame(1, AuthoritativeAuditFactory::createOutboxWorker($this->connection(), $this->clock(), $logPdo)->run()->copied);
            $this->assertSame($log, $this->rows(self::LOG));
            $this->assertSame([], $this->rows(self::PENDING));
        }
    }

    public function testTheDocumentedStatementRebuildsTheLog(): void
    {
        $this->record('first');
        $this->record('second');
        $this->worker()->run();
        $log = $this->rows(self::LOG);
        $this->record('third');
        $this->connection()->exec('DELETE FROM ' . self::LOG);
        $document = file_get_contents(__DIR__ . '/../../../docs/architecture/AUTHORITATIVE_AUDIT_PIPELINE.md');
        $this->assertIsString($document);
        $this->assertSame(1, preg_match('/```sql\n(INSERT.+?)```/s', $document, $matches));

        $this->assertSame(2, $this->connection()->exec($matches[1] ?? ''));
        $this->assertSame(3, $this->worker()->run()->copied);

        $rebuilt = $this->rows(self::LOG);
        $this->assertEqualsCanonicalizing(['first', 'second', 'third'], array_column($rebuilt, 'action'));
        $this->assertEqualsCanonicalizing(
            array_map(static fn(array $row): array => ['id' => 0] + $row, $log),
            array_map(static fn(array $row): array => ['id' => 0] + $row, array_values(array_filter($rebuilt, static fn(array $row): bool => $row['action'] !== 'third'))),
        );
    }

    public function testAFailedEventWaitsIsSetAsideAndCanBeTriedAgain(): void
    {
        $this->record('a long action');
        $this->record('ok');
        $this->connection()->exec('ALTER TABLE ' . self::LOG . ' MODIFY action VARCHAR(5) NOT NULL');

        $result = $this->worker(maxAttempts: 2)->run();
        $this->assertSame([1, 1, 1, 0, 0], [
            $result->copied, $result->failed, $result->status->pending, $result->status->setAside, $result->status->oldestPendingSeconds,
        ]);
        $this->assertSame(['ok'], $this->copiedActions());
        $this->assertSame([1, '2030-01-01 10:01:00.123456', null, 'PDOException 22001 1406'], $this->state());

        // It is not due yet, but it already counts as waiting.
        $early = $this->worker('2030-01-01T10:01:00.123455+00:00', 2)->run();
        $this->assertSame([0, 0, 1, 60], [$early->copied, $early->failed, $early->status->pending, $early->status->oldestPendingSeconds]);

        $second = $this->worker('2030-01-01T10:01:00.123456+00:00', 2)->run();
        $this->assertSame([0, 1, 0, 1, null], [
            $second->copied, $second->failed, $second->status->pending, $second->status->setAside, $second->status->oldestPendingSeconds,
        ]);
        $this->assertSame([2, null, '2030-01-01 10:01:00.123456', 'PDOException 22001 1406'], $this->state());

        $later = $this->worker('2040-01-01T00:00:00+00:00', 2);
        $this->assertSame([0, 0], [$later->run()->copied, $later->run()->failed]);

        // An event that was set aside takes no place in the limit.
        $this->record('next');
        $this->assertSame(1, $later->run(1)->copied);

        $this->connection()->exec('ALTER TABLE ' . self::LOG . ' MODIFY action VARCHAR(128) NOT NULL');
        $this->assertSame(1, $later->retrySetAside());
        $this->assertSame([0, null, null, 'PDOException 22001 1406'], $this->state());
        $this->assertSame(0, $later->retrySetAside());
        $this->assertSame(1, $later->run()->copied);
        $this->assertSame(['ok', 'next', 'a long action'], $this->copiedActions());
    }

    public function testAnEventWithoutAnOutboxRowDoesNotStopTheOthers(): void
    {
        $this->record('gone');
        $this->record('kept');
        $this->connection()->exec('DELETE FROM ' . self::OUTBOX . " WHERE action = 'gone'");

        $result = $this->worker()->run();

        $this->assertSame([1, 1], [$result->copied, $result->failed]);
        $this->assertSame([1, '2030-01-01 10:01:00.123456', null, 'The outbox has no row for the event.'], $this->state());
    }

    public function testTheDocumentedStatementRemovesOnlyEventsWithoutAnOutboxRow(): void
    {
        $this->record('gone');
        $this->record('a long action');
        $this->connection()->exec('DELETE FROM ' . self::OUTBOX . " WHERE action = 'gone'");
        $this->connection()->exec('ALTER TABLE ' . self::LOG . ' MODIFY action VARCHAR(5) NOT NULL');
        $this->assertSame(2, $this->worker(maxAttempts: 1)->run()->status->setAside);
        $document = file_get_contents(__DIR__ . '/../../../docs/architecture/AUTHORITATIVE_AUDIT_PIPELINE.md');
        $this->assertIsString($document);
        $this->assertSame(1, preg_match('/```sql\n(DELETE.+?)```/s', $document, $matches));

        $this->assertSame(1, $this->connection()->exec($matches[1] ?? ''));

        $this->assertSame([1, null, '2030-01-01 10:00:00.123456', 'PDOException 22001 1406'], $this->state());
    }

    public function testAWorkerWithAnOldListChangesNothing(): void
    {
        $this->record('role.assign');
        $now = new DateTimeImmutable(self::TIME);
        $first = new AuthoritativeAuditOutboxQueueMysqlRepository($this->connection(), $this->connection());
        $second = new AuthoritativeAuditOutboxQueueMysqlRepository($other = MysqlTestDatabase::connect(), $other);
        $id = array_key_first($second->due($now, 10));
        $this->assertIsInt($id);

        $first->fail($id, 1, 'first', $now, $now->modify('+1 minute'));
        $this->assertSame([], $second->due($now, 10));
        $this->assertFalse($second->copy($id, $now), 'The event is no longer due.');
        $second->fail($id, 1, 'second', $now, null);
        $this->assertSame([1, '2030-01-01 10:01:00.123456', null, 'first'], $this->state());

        $first->fail($id, 2, 'first', $now, null);
        $this->assertFalse($second->copy($id, $now), 'The event is set aside.');
        $second->fail($id, 3, 'second', $now, $now);
        $this->assertSame([2, null, '2030-01-01 10:00:00.123456', 'first'], $this->state());
        $this->assertSame([], $this->rows(self::LOG));
    }

    public function testARetryWithAnOldListLeavesAnEventAloneThatIsBackInTheQueue(): void
    {
        $this->record('role.assign');
        $this->connection()->exec('RENAME TABLE ' . self::LOG . ' TO hidden_log');
        $this->assertSame(1, $this->worker(maxAttempts: 1)->run()->status->setAside);

        // Another retry and another failure happen after the list was read and before the event is changed.
        $slow = $this->specialConnection(beforeUpdate: function (): void {
            $this->assertSame(1, $this->worker()->retrySetAside());
            $this->assertSame(1, $this->worker()->run()->failed);
        });

        $this->assertSame(0, AuthoritativeAuditFactory::createOutboxWorker($slow, $this->clock())->retrySetAside());
        $this->assertSame([1, '2030-01-01 10:01:00.123456', null, 'PDOException 42S02 1146'], $this->state());
        $this->connection()->exec('RENAME TABLE hidden_log TO ' . self::LOG);
    }

    public function testStatusReportsTheOldestEventAndNeverANegativeAge(): void
    {
        $this->record('role.assign');
        AuthoritativeAuditFactory::create($this->connection(), new FixedClock(new DateTimeImmutable('2030-01-01T10:30:00.123456+00:00')))
            ->record('role.remove', 'LOW', 'ADMIN', 1, 'user', 7, [], 'correlation');

        $this->assertSame(0, $this->worker('2030-01-01T09:00:00+00:00')->status()->oldestPendingSeconds);
        $this->assertSame(3600, $this->worker('2030-01-01T11:00:00+00:00')->status()->oldestPendingSeconds);
    }

    public function testAnInvalidPendingRowIsAStorageFailure(): void
    {
        $this->record('role.assign');
        $this->connection()->exec('ALTER TABLE ' . self::PENDING . ' MODIFY created_at VARCHAR(30) NOT NULL');
        $this->connection()->exec('UPDATE ' . self::PENDING . " SET created_at = 'not a date'");

        try {
            $this->worker()->status();
            $this->fail('The call reported success.');
        } catch (AuthoritativeAuditStorageException $exception) {
            $this->assertInstanceOf(RowHydrationException::class, $exception->getPrevious());
        }
    }

    public function testAFailedEventComesAfterTheOthersAndALowLimitCopiesOne(): void
    {
        $this->record('a long action');
        $this->connection()->exec('ALTER TABLE ' . self::LOG . ' MODIFY action VARCHAR(5) NOT NULL');
        $this->assertSame(1, $this->worker()->run()->failed);
        $this->connection()->exec('ALTER TABLE ' . self::LOG . ' MODIFY action VARCHAR(128) NOT NULL');
        $this->record('new');
        // The index returns the events in this order even when the query does not ask for it.
        $this->connection()->exec('DROP INDEX idx_auth_audit_pending_due ON ' . self::PENDING);
        $worker = $this->worker('2030-01-01T11:00:00+00:00');

        $this->assertSame(1, $worker->run(0)->copied);
        $this->assertSame(['new'], $this->copiedActions());
        $worker->run(-5);
        $this->assertSame(['new', 'a long action'], $this->copiedActions());
    }

    public function testAPayloadThatIsLargerThanTheSortBufferDoesNotStopReading(): void
    {
        $buffer = $this->connection()->query('SELECT @@sort_buffer_size');
        $this->assertNotFalse($buffer);
        $size = $buffer->fetchColumn();
        $this->assertIsInt($size);
        $payload = ['text' => str_repeat('x', 2 * $size)];
        $this->record('small');
        $this->record('large', $payload);
        $this->record('small');
        $this->worker()->run();
        $reader = AuthoritativeAuditFactory::createReader($this->connection());

        $expected = [[], $payload, []];
        $changes = static fn(AuthoritativeAuditViewDTO $event): ?array => $event->changes;
        $this->assertSame($expected, array_map($changes, [...$reader->read()]));
        $this->assertSame($expected, array_map($changes, $reader->find(new AuthoritativeAuditQueryDTO(targetType: 'user'))));
        $page = $reader->paginate(new AuthoritativeAuditAdminQueryRequestDTO(targetType: 'user'));
        $this->assertSame($expected, array_map($changes, $page->items));
    }

    /** @param array<int, mixed> $options */
    #[DataProvider('statementModes')]
    public function testAnEventThatIsTooLargeForTheLogIsCountedAndDoesNotStopTheOthers(array $options, int $quotes, bool $fits): void
    {
        $this->record('large', ['text' => str_repeat('"', $quotes)]);
        $this->record('small');
        $logPdo = $this->specialConnection($options, packet: 10_000);

        $result = AuthoritativeAuditFactory::createOutboxWorker(MysqlTestDatabase::connect(), $this->clock(), $logPdo)->run();

        $this->assertSame($fits ? [2, 0] : [1, 1], [$result->copied, $result->failed]);
        $this->assertSame($fits ? ['large', 'small'] : ['small'], $this->copiedActions());
        if (! $fits) {
            $this->assertSame([1, '2030-01-01 10:01:00.123456', null, 'The event is larger than max_allowed_packet of the log allows.'], $this->state());
        }

        // One database copies the row on the server and has no such limit.
        $this->assertSame($fits ? 0 : 1, $this->worker('2030-01-01T11:00:00+00:00')->run()->copied);
    }

    /** @return iterable<string, array{array<int, mixed>, int, bool}> */
    public static function statementModes(): iterable
    {
        // JSON stores a quote as two bytes, and an emulated statement sends these as four.
        yield 'native, too large' => [[], 3_000, false];
        yield 'native, fits' => [[], 2_000, true];
        yield 'emulated, too large' => [[PDO::ATTR_EMULATE_PREPARES => true], 2_000, false];
        yield 'emulated, fits' => [[PDO::ATTR_EMULATE_PREPARES => true], 1_000, true];
    }

    #[TestWith(['beginTransaction'])]
    #[TestWith(['commit'])]
    public function testAnEventStaysInTheQueueWhenTheTransactionOfTheLogFails(string $fails): void
    {
        $this->record('role.assign');
        $logPdo = $this->specialConnection([PDO::ATTR_ERRMODE => PDO::ERRMODE_SILENT], fails: $fails);

        $result = AuthoritativeAuditFactory::createOutboxWorker(MysqlTestDatabase::connect(), $this->clock(), $logPdo)->run();

        $this->assertSame([0, 1, 1], [$result->copied, $result->failed, $result->status->pending]);
        $this->assertSame([], $this->rows(self::LOG));
    }

    public function testAFailedRollbackDoesNotHideTheFirstFailure(): void
    {
        $this->record('a long action');
        $this->connection()->exec('ALTER TABLE ' . self::LOG . ' MODIFY action VARCHAR(5) NOT NULL');
        $logPdo = $this->specialConnection(fails: 'rollBack');

        AuthoritativeAuditFactory::createOutboxWorker(MysqlTestDatabase::connect(), $this->clock(), $logPdo)->run();

        $this->assertSame([1, '2030-01-01 10:01:00.123456', null, 'PDOException 22001 1406'], $this->state());
    }

    public function testEventsAreReturnedToTheQueueOneByOne(): void
    {
        $this->record('first');
        $this->record('second');
        $this->connection()->exec('RENAME TABLE ' . self::LOG . ' TO hidden_log');
        $this->assertSame(2, $this->worker(maxAttempts: 1)->run()->status->setAside);
        $this->connection()->exec('RENAME TABLE hidden_log TO ' . self::LOG);
        $other = MysqlTestDatabase::connect();
        $other->beginTransaction();
        $held = $other->query('SELECT id FROM ' . self::PENDING . ' ORDER BY id DESC LIMIT 1 FOR UPDATE');
        $this->assertNotFalse($held);
        $held->fetchAll();
        $this->connection()->exec('SET SESSION innodb_lock_wait_timeout = 1');

        // One statement for both events would undo the first one, and would lock a range while it waits for the second.
        try {
            $this->worker()->retrySetAside();
            $this->fail('The call reported success.');
        } catch (AuthoritativeAuditStorageException) {
            $this->assertSame([null, '2030-01-01 10:00:00.123456'], array_column($this->rows(self::PENDING), 'set_aside_at'));
        }
        $other->rollBack();
        $this->assertSame(1, $this->worker()->retrySetAside());
    }

    public function testAnotherWorkerAndTheRecorderDoNotWaitForAnEventInProgress(): void
    {
        $this->record('held');
        $this->record('free');
        $other = MysqlTestDatabase::connect();
        $other->beginTransaction();
        $held = $other->query('SELECT id FROM ' . self::PENDING . ' ORDER BY id LIMIT 1 FOR UPDATE');
        $this->assertNotFalse($held);
        $held->fetchAll();
        $this->connection()->exec('SET SESSION innodb_lock_wait_timeout = 1');

        $this->record('new');
        $result = $this->worker()->run();

        $this->assertSame([2, 0, 1], [$result->copied, $result->failed, $result->status->pending]);
        $this->assertSame(['free', 'new'], $this->copiedActions());
        $this->assertSame(0, $this->worker()->retrySetAside(), 'An event that was not set aside is left alone.');
        $other->rollBack();
        $this->assertSame(1, $this->worker()->run()->copied);
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function testAnUnreachableDatabaseStopsTheRunWithoutAFailedAttempt(bool $loseTheLog): void
    {
        $this->record('first');
        $this->record('second');
        $pdo = MysqlTestDatabase::connect();
        $logPdo = MysqlTestDatabase::connect();
        $id = ($loseTheLog ? $logPdo : $pdo)->query('SELECT CONNECTION_ID()');
        $this->assertNotFalse($id);
        $connectionId = $id->fetchColumn();
        $this->assertIsInt($connectionId);

        // The connection is lost after the first event was copied.
        $clock = new class (new DateTimeImmutable(self::TIME), fn() => $this->connection()->exec("KILL $connectionId")) extends FixedClock {
            private int $calls = 0;

            /** @param Closure(): mixed $disconnect */
            public function __construct(DateTimeImmutable $now, private readonly Closure $disconnect)
            {
                parent::__construct($now);
            }

            public function now(): DateTimeImmutable
            {
                if (++$this->calls === 3) {
                    ($this->disconnect)();
                }

                return parent::now();
            }
        };

        try {
            @AuthoritativeAuditFactory::createOutboxWorker($pdo, $clock, $logPdo)->run();
            $this->fail('The run reported success.');
        } catch (AuthoritativeAuditStorageException) {
            $this->assertSame(['first'], $this->copiedActions());
            $this->assertSame([0, null, null, null], $this->state());
        }
        $this->assertSame(1, $this->worker()->run()->copied);
        $this->assertSame(['first', 'second'], $this->copiedActions());
    }

    /** @param Closure(PDO): mixed $prepare */
    #[DataProvider('unsuitableConnections')]
    public function testAConnectionThatDoesNotCommitByItselfIsRejected(Closure $prepare): void
    {
        $this->record('role.assign');
        $unsuitable = MysqlTestDatabase::connect();
        $prepare($unsuitable);

        foreach ([[$unsuitable, null], [$unsuitable, MysqlTestDatabase::connect()], [MysqlTestDatabase::connect(), $unsuitable]] as [$pdo, $logPdo]) {
            $worker = AuthoritativeAuditFactory::createOutboxWorker($pdo, $this->clock(), $logPdo);
            foreach ([static fn() => $worker->run(), static fn() => $worker->retrySetAside()] as $call) {
                try {
                    $call();
                    $this->fail('The call reported success.');
                } catch (AuthoritativeAuditStorageException $exception) {
                    $this->assertStringContainsString('autocommit', $exception->getMessage());
                }
            }
        }
        $this->assertSame([0, null, null, null], $this->state());
        $this->assertSame([], $this->rows(self::LOG));
    }

    /** @return iterable<string, array{Closure(PDO): mixed}> */
    public static function unsuitableConnections(): iterable
    {
        yield 'open transaction' => [static fn(PDO $pdo): bool => $pdo->beginTransaction()];
        yield 'no autocommit by statement' => [static fn(PDO $pdo): int|false => $pdo->exec('SET autocommit = 0')];
        yield 'no autocommit' => [static fn(PDO $pdo): bool => $pdo->setAttribute(PDO::ATTR_AUTOCOMMIT, 0)];
    }

    public function testAMissingPendingTableFailsTheRunAndTheRecorder(): void
    {
        $this->connection()->exec('DROP TABLE ' . self::PENDING);
        foreach ([fn() => $this->worker()->run(), fn() => $this->worker()->status(), fn() => $this->worker()->retrySetAside(), fn() => $this->record('role.assign')] as $call) {
            try {
                $call();
                $this->fail('The call reported success.');
            } catch (AuthoritativeAuditStorageException $exception) {
                $this->assertNotNull($exception->getPrevious());
            }
        }
        $this->assertSame([], $this->rows(self::OUTBOX));
    }

    /**
     * Connection that reports a smaller packet size, fails at one step of a transaction, or runs code before its first
     * update.
     *
     * @param array<int, mixed> $options
     */
    private function specialConnection(array $options = [], ?int $packet = null, ?string $fails = null, ?Closure $beforeUpdate = null): PDO
    {
        $options += [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false];

        return new class (
            (string) getenv('EVENT_LOGGING_TEST_MYSQL_DSN'),
            (string) getenv('EVENT_LOGGING_TEST_MYSQL_USER'),
            (string) getenv('EVENT_LOGGING_TEST_MYSQL_PASSWORD'),
            $options,
            $packet,
            $fails,
            $beforeUpdate,
        ) extends PDO {
            /** @param array<int, mixed> $options */
            public function __construct(string $dsn, string $user, string $password, array $options, private readonly ?int $packet, private readonly ?string $fails, private ?Closure $beforeUpdate)
            {
                parent::__construct($dsn, $user, $password, $options);
            }

            /** @param array<int, mixed> $options */
            public function prepare(string $query, array $options = []): \PDOStatement|false
            {
                if ($this->beforeUpdate !== null && str_starts_with($query, 'UPDATE')) {
                    $hook = $this->beforeUpdate;
                    $this->beforeUpdate = null;
                    $hook();
                }

                return parent::prepare($this->packet === null ? $query : str_replace('@@max_allowed_packet', (string) $this->packet, $query), $options);
            }

            public function beginTransaction(): bool
            {
                return $this->fails !== 'beginTransaction' && parent::beginTransaction();
            }

            public function commit(): bool
            {
                if ($this->fails !== 'commit') {
                    return parent::commit();
                }
                parent::rollBack();

                return false;
            }

            public function rollBack(): bool
            {
                parent::rollBack();

                return $this->fails !== 'rollBack' ? true : throw new \PDOException('The rollback failed.');
            }
        };
    }

    /** @param array<mixed> $payload */
    private function record(string $action, array $payload = [], ?string $targetId = '7'): void
    {
        AuthoritativeAuditFactory::create($this->connection(), $this->clock())
            ->record($action, 'HIGH', 'ADMIN', 'admin-1', 'user', $targetId, $payload, 'correlation');
    }

    private function worker(string $now = self::TIME, int $maxAttempts = 10): AuthoritativeAuditOutboxWorker
    {
        return AuthoritativeAuditFactory::createOutboxWorker($this->connection(), new FixedClock(new DateTimeImmutable($now)), maxAttempts: $maxAttempts);
    }

    private function clock(): FixedClock
    {
        return new FixedClock(new DateTimeImmutable(self::TIME));
    }

    /** @return list<mixed> Attempts, next attempt, time of setting aside and last error of the one pending event. */
    private function state(): array
    {
        $rows = $this->rows(self::PENDING);
        $this->assertCount(1, $rows);

        return [$rows[0]['attempts'], $rows[0]['next_attempt_at'], $rows[0]['set_aside_at'], $rows[0]['last_error']];
    }

    /** @return list<mixed> */
    private function copiedActions(): array
    {
        return array_column($this->rows(self::LOG), 'action');
    }

    /** @return list<array<string, mixed>> */
    private function rows(string $table): array
    {
        $statement = $this->connection()->query("SELECT * FROM $table ORDER BY id");
        $this->assertNotFalse($statement);
        /** @var list<array<string, mixed>> $rows */
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);

        return $rows;
    }

    private function connection(): PDO
    {
        return $this->pdo ?? throw new RuntimeException('The integration connection is missing.');
    }
}
