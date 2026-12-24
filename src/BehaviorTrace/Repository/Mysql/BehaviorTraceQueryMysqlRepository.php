<?php

declare(strict_types=1);

namespace Maatify\EventLogging\BehaviorTrace\Repository\Mysql;

use Maatify\EventLogging\BehaviorTrace\Criteria\BehaviorTraceCursorDTO;
use Maatify\EventLogging\BehaviorTrace\Criteria\BehaviorTraceQueryDTO;
use Maatify\EventLogging\BehaviorTrace\DTO\BehaviorTraceEventDTO;
use Maatify\EventLogging\BehaviorTrace\Exception\BehaviorTraceStorageException;
use Maatify\EventLogging\BehaviorTrace\Mapper\BehaviorTraceRowMapper;
use Maatify\EventLogging\BehaviorTrace\Repository\BehaviorTraceQueryInterface;
use Maatify\EventLogging\BehaviorTrace\Service\BehaviorTraceDefaultPolicy;
use Maatify\EventLogging\BehaviorTrace\Service\BehaviorTracePolicyInterface;
use Maatify\EventLogging\Common\DateTimeFormat;
use Maatify\EventLogging\Common\Repository\Mysql\StatementExecutor;
use Maatify\EventLogging\Exception\RowHydrationException;
use PDO;
use PDOException;

/** Reads behavior trace events from the MySQL table `maa_event_logging_behavior_trace`. */
class BehaviorTraceQueryMysqlRepository implements BehaviorTraceQueryInterface
{
    private const TABLE_NAME = 'maa_event_logging_behavior_trace';

    private BehaviorTraceRowMapper $mapper;

    /** @param BehaviorTracePolicyInterface|null $policy Converts the stored actor type. Null uses the default policy. */
    public function __construct(
        private readonly PDO $pdo,
        ?BehaviorTracePolicyInterface $policy = null,
    ) {
        $this->mapper = new BehaviorTraceRowMapper(
            $policy ?? new BehaviorTraceDefaultPolicy(),
        );
    }


    /**
     * Sorts by time and then ID, newest first. A limit below 1 is raised to 1. An exception from the host policy
     * reaches the caller unchanged.
     *
     * @return array<BehaviorTraceEventDTO>
     * @throws BehaviorTraceStorageException When the database fails or a stored row is invalid.
     */
    public function find(BehaviorTraceQueryDTO $query): array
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

        if ($query->entityType !== null) {
            $conditions[] = 'entity_type = :entity_type';
            $params['entity_type'] = $query->entityType;
        }

        if ($query->entityId !== null) {
            $conditions[] = 'entity_id = :entity_id';
            $params['entity_id'] = $query->entityId;
        }

        if ($query->action !== null) {
            $conditions[] = 'action = :action';
            $params['action'] = $query->action;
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
            $params['cursor_at_before'] = DateTimeFormat::toUtcStorage($query->cursorOccurredAt);
            $params['cursor_at_equal'] = DateTimeFormat::toUtcStorage($query->cursorOccurredAt);
            $params['cursor_id'] = $query->cursorId;
        }

        $whereClause = $conditions === [] ? '' : 'WHERE ' . implode(' AND ', $conditions);
        $limit = max(1, $query->limit);
        $sql = sprintf('SELECT * FROM %s %s ORDER BY occurred_at DESC, id DESC LIMIT %d', self::TABLE_NAME, $whereClause, $limit);

        try {
            $rows = StatementExecutor::fetchAll(StatementExecutor::execute($this->pdo, $sql, $params));
        } catch (PDOException $e) {
            throw new BehaviorTraceStorageException('Failed to query BehaviorTrace records: ' . $e->getMessage(), 0, $e);
        }

        return array_map($this->mapRow(...), $rows);
    }

    /**
     * Sorts by time and then ID, oldest first. A limit below 1 is raised to 1. The query runs, and can fail, while
     * the result is iterated. An exception from the host policy reaches the caller unchanged.
     *
     * @return iterable<BehaviorTraceEventDTO>
     * @throws BehaviorTraceStorageException When the database fails or a stored row is invalid.
     */
    public function read(?BehaviorTraceCursorDTO $cursor, int $limit = 100): iterable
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
     * @throws BehaviorTraceStorageException When the query or a later fetch fails.
     */
    private function readRows(string $sql, array $params): iterable
    {
        try {
            $statement = StatementExecutor::execute($this->pdo, $sql, $params);
            while (($row = StatementExecutor::fetchNext($statement)) !== null) {
                yield $row;
            }
        } catch (PDOException $e) {
            throw new BehaviorTraceStorageException('Failed to read behavior trace: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Runs outside the storage boundary, so an exception from the host policy keeps its identity.
     *
     * @param array<string, mixed> $row
     *
     * @throws BehaviorTraceStorageException When the stored row is invalid.
     */
    private function mapRow(array $row): BehaviorTraceEventDTO
    {
        try {
            return $this->mapper->map($row);
        } catch (RowHydrationException $e) {
            throw new BehaviorTraceStorageException('Failed to map BehaviorTrace row: ' . $e->getMessage(), 0, $e);
        }
    }
}
