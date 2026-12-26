<?php

declare(strict_types=1);

namespace Maatify\EventLogging\SecuritySignals\Repository\Mysql;

use Maatify\EventLogging\Common\DateTimeFormat;
use Maatify\EventLogging\Common\Repository\Mysql\StatementExecutor;
use Maatify\EventLogging\Exception\RowHydrationException;
use Maatify\EventLogging\SecuritySignals\Criteria\SecuritySignalsCursorDTO;
use Maatify\EventLogging\SecuritySignals\Criteria\SecuritySignalsQueryDTO;
use Maatify\EventLogging\SecuritySignals\DTO\SecuritySignalsViewDTO;
use Maatify\EventLogging\SecuritySignals\Exception\SecuritySignalsStorageException;
use Maatify\EventLogging\SecuritySignals\Mapper\SecuritySignalsRowMapper;
use Maatify\EventLogging\SecuritySignals\Repository\SecuritySignalsQueryInterface;
use PDO;
use PDOException;

/** Reads security signals from the MySQL table `maa_event_logging_security_signals`. */
final class SecuritySignalsQueryMysqlRepository implements SecuritySignalsQueryInterface
{
    private const TABLE_NAME = 'maa_event_logging_security_signals';

    private readonly SecuritySignalsRowMapper $mapper;

    public function __construct(private readonly PDO $pdo)
    {
        $this->mapper = new SecuritySignalsRowMapper();
    }

    /**
     * Sorts by time and then ID, newest first. A limit below 1 is raised to 1.
     *
     * @return array<SecuritySignalsViewDTO>
     * @throws SecuritySignalsStorageException When the database fails or a stored row is invalid.
     */
    public function find(SecuritySignalsQueryDTO $query): array
    {
        $conditions = [];
        $params = [];

        if ($query->actorType !== null) {
            $conditions[] = 'actor_type = :actor_type';
            $params['actor_type'] = $query->actorType;
        }

        if ($query->actorId !== null) {
            $conditions[] = 'actor_id = :actor_id';
            $params['actor_id'] = $query->actorId;
        }

        if ($query->signalType !== null) {
            $conditions[] = 'signal_type = :signal_type';
            $params['signal_type'] = $query->signalType;
        }

        if ($query->severity !== null) {
            $conditions[] = 'severity = :severity';
            $params['severity'] = $query->severity;
        }

        if ($query->requestId !== null) {
            $conditions[] = 'request_id = :request_id';
            $params['request_id'] = $query->requestId;
        }

        if ($query->correlationId !== null) {
            $conditions[] = 'correlation_id = :correlation_id';
            $params['correlation_id'] = $query->correlationId;
        }

        if ($query->after !== null) {
            $conditions[] = 'occurred_at >= :after';
            $params['after'] = DateTimeFormat::toUtcStorage($query->after);
        }
        if ($query->before !== null) {
            $conditions[] = 'occurred_at <= :before';
            $params['before'] = DateTimeFormat::toUtcStorage($query->before);
        }
        if ($query->cursorOccurredAt !== null && $query->cursorId !== null) {
            $conditions[] = '(occurred_at < :cursor_at_before OR (occurred_at = :cursor_at_equal AND id < :cursor_id))';
            $cursorAt = DateTimeFormat::toUtcStorage($query->cursorOccurredAt);
            $params['cursor_at_before'] = $cursorAt;
            $params['cursor_at_equal'] = $cursorAt;
            $params['cursor_id'] = $query->cursorId;
        }

        $where = $conditions === [] ? '' : 'WHERE ' . implode(' AND ', $conditions);
        $limit = max(1, $query->limit);
        $sql = sprintf('SELECT * FROM %s %s ORDER BY occurred_at DESC, id DESC LIMIT %d', self::TABLE_NAME, $where, $limit);

        try {
            $stmt = StatementExecutor::execute($this->pdo, $sql, $params);
            $rows = StatementExecutor::fetchAll($stmt);
        } catch (PDOException $e) {
            throw new SecuritySignalsStorageException('Failed to query SecuritySignals records: ' . $e->getMessage(), 0, $e);
        }

        return array_map($this->mapRow(...), $rows);
    }

    /**
     * Sorts by time and then ID, oldest first. A limit below 1 is raised to 1. The query runs, and can fail, while
     * the result is iterated.
     *
     * @return iterable<SecuritySignalsViewDTO>
     * @throws SecuritySignalsStorageException When the database fails or a stored row is invalid.
     */
    public function read(?SecuritySignalsCursorDTO $cursor, int $limit = 100): iterable
    {
        $sql = sprintf(
            'SELECT * FROM %s WHERE 1=1',
            self::TABLE_NAME,
        );

        $params = [];

        if ($cursor) {
            $sql .= ' AND (occurred_at > :last_occurred_at OR (occurred_at = :last_occurred_at_eq AND id > :last_id))';
            $params[':last_occurred_at'] = DateTimeFormat::toUtcStorage($cursor->lastOccurredAt);
            $params[':last_occurred_at_eq'] = DateTimeFormat::toUtcStorage($cursor->lastOccurredAt);
            $params[':last_id'] = $cursor->lastId;
        }

        $sql .= ' ORDER BY occurred_at ASC, id ASC LIMIT ' . max(1, $limit);

        foreach ($this->readRows($sql, $params) as $row) {
            yield $this->mapRow($row);
        }
    }

    /**
     * @param array<string, int|string|null> $params
     *
     * @return iterable<array<string, mixed>>
     *
     * @throws SecuritySignalsStorageException When the query or a later fetch fails.
     */
    private function readRows(string $sql, array $params): iterable
    {
        try {
            $statement = StatementExecutor::execute($this->pdo, $sql, $params);
            while (($row = StatementExecutor::fetchNext($statement)) !== null) {
                yield $row;
            }
        } catch (PDOException $e) {
            throw new SecuritySignalsStorageException('Failed to read security signals: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @param array<string, mixed> $row
     *
     * @throws SecuritySignalsStorageException When the stored row is invalid.
     */
    private function mapRow(array $row): SecuritySignalsViewDTO
    {
        try {
            return $this->mapper->map($row);
        } catch (RowHydrationException $e) {
            throw new SecuritySignalsStorageException('Failed to map SecuritySignals row: ' . $e->getMessage(), 0, $e);
        }
    }
}
