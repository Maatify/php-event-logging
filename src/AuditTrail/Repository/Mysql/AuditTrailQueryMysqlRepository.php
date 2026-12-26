<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuditTrail\Repository\Mysql;

use Maatify\EventLogging\AuditTrail\Criteria\AuditTrailCursorDTO;
use Maatify\EventLogging\AuditTrail\Criteria\AuditTrailQueryDTO;
use Maatify\EventLogging\AuditTrail\DTO\AuditTrailViewDTO;
use Maatify\EventLogging\AuditTrail\Exception\AuditTrailStorageException;
use Maatify\EventLogging\AuditTrail\Mapper\AuditTrailRowMapper;
use Maatify\EventLogging\AuditTrail\Repository\AuditTrailQueryInterface;
use Maatify\EventLogging\Common\DateTimeFormat;
use Maatify\EventLogging\Common\Repository\Mysql\EventTables;
use Maatify\EventLogging\Common\Repository\Mysql\StatementExecutor;
use Maatify\EventLogging\Exception\RowHydrationException;
use PDO;
use PDOException;

/** Reads audit trail events from the MySQL table `maa_event_logging_audit_trail`, and from its archive table if the host wants it. */
final class AuditTrailQueryMysqlRepository implements AuditTrailQueryInterface
{
    private AuditTrailRowMapper $mapper;
    private EventTables $tables;

    /** @param bool $includeArchive Whether to read the archive table as well, which must then exist. */
    public function __construct(
        private readonly PDO $pdo,
        bool $includeArchive = false,
    ) {
        $this->tables = new EventTables('maa_event_logging_audit_trail', $includeArchive);
        $this->mapper = new AuditTrailRowMapper();
    }

    /**
     * Sorts by time and then ID, newest first. A limit below 1 is raised to 1.
     *
     * @return array<AuditTrailViewDTO>
     * @throws AuditTrailStorageException When the database fails or a stored row is invalid.
     */
    public function find(AuditTrailQueryDTO $query): array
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

        if ($query->eventKey !== null) {
            $conditions[] = 'event_key = :event_key';
            $params['event_key'] = $query->eventKey;
        }


        if ($query->entityType !== null) {
            $conditions[] = 'entity_type = :entity_type';
            $params['entity_type'] = $query->entityType;
        }

        if ($query->entityId !== null) {
            $conditions[] = 'entity_id = :entity_id';
            $params['entity_id'] = $query->entityId;
        }

        if ($query->subjectType !== null) {
            $conditions[] = 'subject_type = :subject_type';
            $params['subject_type'] = $query->subjectType;
        }

        if ($query->subjectId !== null) {
            $conditions[] = 'subject_id = :subject_id';
            $params['subject_id'] = $query->subjectId;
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

        // Cursor pagination (Next Page logic for DESC order)
        if ($query->cursorOccurredAt !== null && $query->cursorId !== null) {
            $conditions[] = '(occurred_at < :cursor_at_before OR (occurred_at = :cursor_at_equal AND id < :cursor_id))';
            $params['cursor_at_before'] = DateTimeFormat::toUtcStorage($query->cursorOccurredAt);
            $params['cursor_at_equal'] = DateTimeFormat::toUtcStorage($query->cursorOccurredAt);
            $params['cursor_id'] = $query->cursorId;
        }

        $whereClause = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
        $limit = max(1, $query->limit);
        [$sql, $params] = $this->tables->select(AuditTrailRowMapper::COLUMNS, $whereClause, $params, " ORDER BY occurred_at DESC, id DESC LIMIT $limit");

        try {
            $stmt = StatementExecutor::execute($this->pdo, $sql, $params);
            $rows = StatementExecutor::fetchAll($stmt);
        } catch (PDOException $e) {
            throw new AuditTrailStorageException(
                message: "Failed to query audit trail: " . $e->getMessage(),
                previous: $e,
            );
        }

        return array_map($this->mapRow(...), $rows);
    }

    /**
     * Sorts by time and then ID, oldest first. A limit below 1 is raised to 1. The query runs, and can fail, while
     * the result is iterated.
     *
     * @return iterable<AuditTrailViewDTO>
     * @throws AuditTrailStorageException When the database fails or a stored row is invalid.
     */
    public function read(?AuditTrailCursorDTO $cursor, int $limit = 100): iterable
    {
        $where = '';
        $params = [];

        if ($cursor) {
            $where = ' WHERE (occurred_at > :last_occurred_at OR (occurred_at = :last_occurred_at_eq AND id > :last_id))';
            $params[':last_occurred_at'] = DateTimeFormat::toUtcStorage($cursor->lastOccurredAt);
            $params[':last_occurred_at_eq'] = DateTimeFormat::toUtcStorage($cursor->lastOccurredAt);
            $params[':last_id'] = $cursor->lastId;
        }

        [$sql, $params] = $this->tables->select(AuditTrailRowMapper::COLUMNS, $where, $params, ' ORDER BY occurred_at ASC, id ASC LIMIT ' . max(1, $limit));

        foreach ($this->readRows($sql, $params) as $row) {
            yield $this->mapRow($row);
        }
    }

    /**
     * @param array<string, int|string|null> $params
     *
     * @return iterable<array<string, mixed>>
     *
     * @throws AuditTrailStorageException When the query or a later fetch fails.
     */
    private function readRows(string $sql, array $params): iterable
    {
        try {
            $statement = StatementExecutor::execute($this->pdo, $sql, $params);
            while (($row = StatementExecutor::fetchNext($statement)) !== null) {
                yield $row;
            }
        } catch (PDOException $e) {
            throw new AuditTrailStorageException('Failed to read audit trail: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @param array<string, mixed> $row
     *
     * @throws AuditTrailStorageException When the stored row is invalid.
     */
    private function mapRow(array $row): AuditTrailViewDTO
    {
        try {
            return $this->mapper->map($row);
        } catch (RowHydrationException $e) {
            throw new AuditTrailStorageException('Failed to map audit trail row: ' . $e->getMessage(), 0, $e);
        }
    }
}
