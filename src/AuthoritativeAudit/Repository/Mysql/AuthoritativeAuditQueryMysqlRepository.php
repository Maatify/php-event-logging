<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuthoritativeAudit\Repository\Mysql;

use Maatify\EventLogging\AuthoritativeAudit\Criteria\AuthoritativeAuditQueryDTO;
use Maatify\EventLogging\AuthoritativeAudit\DTO\AuthoritativeAuditViewDTO;
use Maatify\EventLogging\AuthoritativeAudit\Exception\AuthoritativeAuditStorageException;
use Maatify\EventLogging\AuthoritativeAudit\Mapper\AuthoritativeAuditRowMapper;
use Maatify\EventLogging\AuthoritativeAudit\Repository\AuthoritativeAuditQueryInterface;
use Maatify\EventLogging\Common\DateTimeFormat;
use Maatify\EventLogging\Common\Repository\Mysql\StatementExecutor;
use Maatify\EventLogging\Exception\RowHydrationException;
use PDO;
use PDOException;

/** Reads authoritative audit events from the MySQL table `maa_event_logging_authoritative_audit_log`. */
final class AuthoritativeAuditQueryMysqlRepository implements AuthoritativeAuditQueryInterface
{
    private const TABLE_NAME = 'maa_event_logging_authoritative_audit_log';

    private readonly AuthoritativeAuditRowMapper $mapper;

    public function __construct(private readonly PDO $pdo)
    {
        $this->mapper = new AuthoritativeAuditRowMapper();
    }

    /**
     * Sorts by time and then ID, newest first. A limit below 1 is raised to 1.
     *
     * @return array<AuthoritativeAuditViewDTO>
     * @throws AuthoritativeAuditStorageException When the database fails or a stored row is invalid.
     */
    public function find(AuthoritativeAuditQueryDTO $query): array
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

        if ($query->action !== null) {
            $conditions[] = 'action = :action';
            $params['action'] = $query->action;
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
            $formattedCursorDate = DateTimeFormat::toUtcStorage($query->cursorOccurredAt);
            $params['cursor_at_before'] = $formattedCursorDate;
            $params['cursor_at_equal'] = $formattedCursorDate;
            $params['cursor_id'] = $query->cursorId;
        }

        $where = $conditions === [] ? '' : 'WHERE ' . implode(' AND ', $conditions);
        $limit = max(1, $query->limit);
        $sql = sprintf('SELECT * FROM %s %s ORDER BY occurred_at DESC, id DESC LIMIT %d', self::TABLE_NAME, $where, $limit);

        try {
            $stmt = StatementExecutor::execute($this->pdo, $sql, $params);
            $rows = StatementExecutor::fetchAll($stmt);
            $results = [];
            foreach ($rows as $row) {
                $results[] = $this->mapper->map($row);
            }

            return $results;
        } catch (PDOException $e) {
            throw new AuthoritativeAuditStorageException('Failed to query AuthoritativeAudit records: ' . $e->getMessage(), 0, $e);
        } catch (RowHydrationException $e) {
            throw new AuthoritativeAuditStorageException('Failed to map AuthoritativeAudit row: ' . $e->getMessage(), 0, $e);
        }
    }
}
