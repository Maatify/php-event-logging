<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DeliveryOperations\Repository\Mysql;

use Maatify\EventLogging\Common\DateTimeFormat;
use Maatify\EventLogging\Common\Repository\Mysql\StatementExecutor;
use Maatify\EventLogging\DeliveryOperations\Criteria\DeliveryOperationsCursorDTO;
use Maatify\EventLogging\DeliveryOperations\Criteria\DeliveryOperationsQueryDTO;
use Maatify\EventLogging\DeliveryOperations\DTO\DeliveryOperationsViewDTO;
use Maatify\EventLogging\DeliveryOperations\Exception\DeliveryOperationsStorageException;
use Maatify\EventLogging\DeliveryOperations\Mapper\DeliveryOperationsRowMapper;
use Maatify\EventLogging\DeliveryOperations\Repository\DeliveryOperationsQueryInterface;
use Maatify\EventLogging\Exception\RowHydrationException;
use PDO;
use PDOException;

/** Reads delivery operations from the MySQL table `maa_event_logging_delivery_operations`. */
final class DeliveryOperationsQueryMysqlRepository implements DeliveryOperationsQueryInterface
{
    private const TABLE_NAME = 'maa_event_logging_delivery_operations';

    private readonly DeliveryOperationsRowMapper $mapper;

    public function __construct(private readonly PDO $pdo)
    {
        $this->mapper = new DeliveryOperationsRowMapper();
    }

    /**
     * Sorts by time and then ID, newest first. A limit below 1 is raised to 1.
     *
     * @return array<DeliveryOperationsViewDTO>
     * @throws DeliveryOperationsStorageException When the database fails or a stored row is invalid.
     */
    public function find(DeliveryOperationsQueryDTO $query): array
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

        if ($query->targetType !== null) {
            $conditions[] = 'target_type = :target_type';
            $params['target_type'] = $query->targetType;
        }

        if ($query->targetId !== null) {
            $conditions[] = 'target_id = :target_id';
            $params['target_id'] = $query->targetId;
        }

        if ($query->channel !== null) {
            $conditions[] = 'channel = :channel';
            $params['channel'] = $query->channel;
        }

        if ($query->operationType !== null) {
            $conditions[] = 'operation_type = :operation_type';
            $params['operation_type'] = $query->operationType;
        }

        if ($query->status !== null) {
            $conditions[] = 'status = :status';
            $params['status'] = $query->status;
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
            throw new DeliveryOperationsStorageException('Failed to query DeliveryOperations records: ' . $e->getMessage(), 0, $e);
        }

        return array_map($this->mapRow(...), $rows);
    }

    /**
     * Sorts by time and then ID, oldest first. A limit below 1 is raised to 1. The query runs, and can fail, while
     * the result is iterated.
     *
     * @return iterable<DeliveryOperationsViewDTO>
     * @throws DeliveryOperationsStorageException When the database fails or a stored row is invalid.
     */
    public function read(?DeliveryOperationsCursorDTO $cursor, int $limit = 100): iterable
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
     * @throws DeliveryOperationsStorageException When the query or a later fetch fails.
     */
    private function readRows(string $sql, array $params): iterable
    {
        try {
            $statement = StatementExecutor::execute($this->pdo, $sql, $params);
            while (($row = StatementExecutor::fetchNext($statement)) !== null) {
                yield $row;
            }
        } catch (PDOException $e) {
            throw new DeliveryOperationsStorageException('Failed to read delivery operations: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @param array<string, mixed> $row
     *
     * @throws DeliveryOperationsStorageException When the stored row is invalid.
     */
    private function mapRow(array $row): DeliveryOperationsViewDTO
    {
        try {
            return $this->mapper->map($row);
        } catch (RowHydrationException $e) {
            throw new DeliveryOperationsStorageException('Failed to map DeliveryOperations row: ' . $e->getMessage(), 0, $e);
        }
    }
}
