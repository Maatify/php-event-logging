<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuthoritativeAudit\Repository\Mysql;

use DateTimeImmutable;
use Maatify\EventLogging\AuthoritativeAudit\DTO\AuthoritativeAuditOutboxStatusDTO;
use Maatify\EventLogging\AuthoritativeAudit\Exception\AuthoritativeAuditStorageException;
use Maatify\EventLogging\AuthoritativeAudit\Repository\AuthoritativeAuditOutboxQueueInterface;
use Maatify\EventLogging\Common\DateTimeFormat;
use Maatify\EventLogging\Common\Repository\Mysql\RowReader;
use Maatify\EventLogging\Common\Repository\Mysql\StatementExecutor;
use Maatify\EventLogging\Exception\RowHydrationException;
use PDO;
use PDOException;
use Throwable;

/**
 * Keeps the queue in the MySQL table `maa_event_logging_authoritative_audit_pending`. The log can be in another database.
 *
 * Every event has its own short transaction. Its row is locked by its primary key, so the recorder does not wait for an
 * event in progress, and another worker skips it.
 *
 * @internal
 */
final readonly class AuthoritativeAuditOutboxQueueMysqlRepository implements AuthoritativeAuditOutboxQueueInterface
{
    private const string PENDING = 'maa_event_logging_authoritative_audit_pending';

    private const string INSERT_INTO_LOG = 'INSERT INTO maa_event_logging_authoritative_audit_log'
        . ' (event_id, actor_type, actor_id, action, target_type, target_id, risk_level, changes, correlation_id, occurred_at)';

    private const string SELECT_EVENT = 'SELECT event_id, actor_type, actor_id, action, target_type, target_id, risk_level, payload,'
        . ' correlation_id, created_at FROM maa_event_logging_authoritative_audit_outbox WHERE event_id = :event_id';

    /** Keeps a row that the log already has, so copying an event twice is harmless. */
    private const string KEEP_EXISTING = ' ON DUPLICATE KEY UPDATE maa_event_logging_authoritative_audit_log.event_id'
        . ' = maa_event_logging_authoritative_audit_log.event_id';

    /** Room for the statement itself in a packet to the server of the log. */
    private const int PACKET_RESERVE = 4096;

    public function __construct(private PDO $pdo, private PDO $logPdo) {}

    /** A limit below 1 is raised to 1. */
    public function due(DateTimeImmutable $now, int $limit): array
    {
        return $this->guard(function () use ($now, $limit): array {
            $this->assertCommitsByItself();

            $rows = $this->rows($this->pdo, sprintf(
                'SELECT id, attempts FROM %s WHERE set_aside_at IS NULL AND (next_attempt_at IS NULL OR next_attempt_at <= :now)'
                . ' ORDER BY next_attempt_at, id LIMIT %d',
                self::PENDING,
                max(1, $limit),
            ), [':now' => DateTimeFormat::toUtcStorage($now)]);

            $due = [];
            foreach ($rows as $row) {
                $reader = new RowReader($row);
                $due[$reader->requiredInt('id')] = $reader->requiredInt('attempts');
            }

            return $due;
        });
    }

    public function copy(int $id, DateTimeImmutable $now): bool
    {
        return $this->guard(fn(): bool => $this->transaction($this->pdo, function () use ($id, $now): bool {
            $pending = $this->rows($this->pdo, sprintf(
                'SELECT event_id FROM %s WHERE id = :id AND set_aside_at IS NULL AND (next_attempt_at IS NULL OR next_attempt_at <= :now)'
                . ' FOR UPDATE SKIP LOCKED',
                self::PENDING,
            ), [':id' => $id, ':now' => DateTimeFormat::toUtcStorage($now)]);
            if ($pending === []) {
                return false;
            }

            $eventId = [':event_id' => (new RowReader($pending[0]))->requiredString('event_id')];
            if ($this->rows($this->pdo, 'SELECT 1 FROM maa_event_logging_authoritative_audit_outbox WHERE event_id = :event_id', $eventId) === []) {
                throw new AuthoritativeAuditStorageException('The outbox has no row for the event.');
            }

            if ($this->logPdo === $this->pdo) {
                // The server copies the row itself, so the size of a statement does not limit the event.
                StatementExecutor::execute($this->pdo, self::INSERT_INTO_LOG . ' ' . self::SELECT_EVENT . self::KEEP_EXISTING, $eventId);
            } else {
                // The log must be committed before the event leaves the queue. After a crash in between, it is copied again.
                $event = $this->rows($this->pdo, self::SELECT_EVENT, $eventId)[0] ?? [];
                $this->transaction($this->logPdo, fn() => $this->insertIntoLog($event));
            }
            StatementExecutor::execute($this->pdo, sprintf('DELETE FROM %s WHERE id = :id', self::PENDING), [':id' => $id]);

            return true;
        }));
    }

    public function fail(int $id, int $attempts, string $error, DateTimeImmutable $now, ?DateTimeImmutable $nextAttemptAt): void
    {
        $this->guard(function () use ($id, $attempts, $error, $now, $nextAttemptAt): void {
            $this->rows($this->logPdo, 'SELECT 1', []);

            // Another worker may have copied the event, or recorded its own failure, since this one read it.
            StatementExecutor::execute($this->pdo, sprintf(
                'UPDATE %s SET attempts = :attempts, last_error = :error, next_attempt_at = :next, set_aside_at = :set_aside'
                . ' WHERE id = :id AND attempts = :previous AND set_aside_at IS NULL',
                self::PENDING,
            ), [
                ':attempts' => $attempts,
                ':error' => $error,
                ':next' => $nextAttemptAt === null ? null : DateTimeFormat::toUtcStorage($nextAttemptAt),
                ':set_aside' => $nextAttemptAt === null ? DateTimeFormat::toUtcStorage($now) : null,
                ':id' => $id,
                ':previous' => $attempts - 1,
            ]);
        });
    }

    public function status(DateTimeImmutable $now): AuthoritativeAuditOutboxStatusDTO
    {
        return $this->guard(function () use ($now): AuthoritativeAuditOutboxStatusDTO {
            $reader = new RowReader($this->rows($this->pdo, sprintf(
                'SELECT COUNT(*) AS total, COUNT(set_aside_at) AS set_aside, MIN(IF(set_aside_at IS NULL, created_at, NULL)) AS oldest FROM %s',
                self::PENDING,
            ), [])[0] ?? []);
            $setAside = $reader->requiredInt('set_aside');
            $oldest = $reader->nullableDate('oldest');

            return new AuthoritativeAuditOutboxStatusDTO(
                pending: $reader->requiredInt('total') - $setAside,
                setAside: $setAside,
                oldestPendingSeconds: $oldest === null ? null : max(0, $now->getTimestamp() - $oldest->getTimestamp()),
            );
        });
    }

    public function retrySetAside(): int
    {
        return $this->guard(function (): int {
            $this->assertCommitsByItself();

            // One update for all of them would lock a range of the index and make the recorder wait.
            $count = 0;
            foreach ($this->rows($this->pdo, sprintf('SELECT id FROM %s WHERE set_aside_at IS NOT NULL ORDER BY id', self::PENDING), []) as $row) {
                $count += StatementExecutor::execute($this->pdo, sprintf(
                    'UPDATE %s SET attempts = 0, next_attempt_at = NULL, set_aside_at = NULL WHERE id = :id AND set_aside_at IS NOT NULL',
                    self::PENDING,
                ), [':id' => (new RowReader($row))->requiredInt('id')])->rowCount();
            }

            return $count;
        });
    }

    /**
     * Rows that the host has not committed must not be taken as stored.
     *
     * The server is asked, because PDO does not notice a `SET autocommit` statement. Such a query opens no transaction.
     *
     * @throws AuthoritativeAuditStorageException|PDOException|RowHydrationException
     */
    private function assertCommitsByItself(): void
    {
        foreach ([$this->pdo, $this->logPdo] as $pdo) {
            if ($pdo->inTransaction() || (new RowReader($this->rows($pdo, 'SELECT @@autocommit AS autocommit', [])[0] ?? []))->requiredInt('autocommit') !== 1) {
                throw new AuthoritativeAuditStorageException('The outbox worker needs connections in autocommit mode without an open transaction.');
            }
        }
    }

    /**
     * @param array<string, mixed> $event Row of the outbox.
     *
     * @throws AuthoritativeAuditStorageException|PDOException|RowHydrationException
     */
    private function insertIntoLog(array $event): void
    {
        $reader = new RowReader($event);
        $values = [
            ':event_id' => $reader->requiredString('event_id'),
            ':actor_type' => $reader->requiredString('actor_type'),
            ':actor_id' => $reader->nullableId('actor_id'),
            ':action' => $reader->requiredString('action'),
            ':target_type' => $reader->requiredString('target_type'),
            ':target_id' => $reader->nullableId('target_id'),
            ':risk_level' => $reader->requiredString('risk_level'),
            ':changes' => $reader->requiredString('payload'),
            ':correlation_id' => $reader->requiredString('correlation_id'),
            ':occurred_at' => $reader->requiredString('created_at'),
        ];

        // The server closes the connection when a packet is too large. That would look like a lost database and stop
        // every run at this event. Emulated statements send the values as quoted text, which is longer.
        $emulated = (bool) $this->logPdo->getAttribute(PDO::ATTR_EMULATE_PREPARES);
        $size = self::PACKET_RESERVE;
        foreach ($values as $value) {
            $size += strlen($emulated ? (string) $this->logPdo->quote((string) $value) : (string) $value);
        }
        $limit = $this->rows($this->logPdo, 'SELECT @@max_allowed_packet AS packet', [])[0] ?? [];
        if ($size > (new RowReader($limit))->requiredInt('packet')) {
            throw new AuthoritativeAuditStorageException('The event is larger than max_allowed_packet of the log allows.');
        }

        StatementExecutor::execute($this->logPdo, self::INSERT_INTO_LOG . ' VALUES (' . implode(', ', array_keys($values)) . ')' . self::KEEP_EXISTING, $values);
    }

    /**
     * @param array<string, int|string|null> $parameters
     *
     * @return list<array<string, mixed>>
     *
     * @throws PDOException
     */
    private function rows(PDO $pdo, string $sql, array $parameters): array
    {
        return StatementExecutor::fetchAll(StatementExecutor::execute($pdo, $sql, $parameters));
    }

    /**
     * @template T
     * @param callable(): T $work
     * @return T
     * @throws PDOException Also when PDO only returns false.
     */
    private function transaction(PDO $pdo, callable $work): mixed
    {
        if (! $pdo->beginTransaction()) {
            throw new PDOException('The transaction could not be started.');
        }

        try {
            $result = $work();
            if (! $pdo->commit()) {
                throw new PDOException('The transaction could not be committed.');
            }
        } catch (Throwable $failure) {
            try {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
            } catch (PDOException) {
                // The first failure is the one to report. A lost connection rolls back by itself.
            }

            throw $failure;
        }

        return $result;
    }

    /**
     * @template T
     * @param callable(): T $work
     * @return T
     * @throws AuthoritativeAuditStorageException
     */
    private function guard(callable $work): mixed
    {
        try {
            return $work();
        } catch (PDOException|RowHydrationException $e) {
            throw new AuthoritativeAuditStorageException('Outbox worker failed: ' . $e->getMessage(), 0, $e);
        }
    }
}
