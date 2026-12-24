<?php

declare(strict_types=1);

namespace Maatify\EventLogging\SecuritySignals\Repository\Mysql;

use Maatify\EventLogging\Common\DateTimeFormat;
use Maatify\EventLogging\Common\Repository\Mysql\StatementExecutor;
use Maatify\EventLogging\Exception\RowHydrationException;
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
            $results = [];
            foreach ($rows as $row) {
                $results[] = $this->mapper->map($row);
            }

            return $results;
        } catch (PDOException $e) {
            throw new SecuritySignalsStorageException('Failed to query SecuritySignals records: ' . $e->getMessage(), 0, $e);
        } catch (RowHydrationException $e) {
            throw new SecuritySignalsStorageException('Failed to map SecuritySignals row: ' . $e->getMessage(), 0, $e);
        }
    }
}
