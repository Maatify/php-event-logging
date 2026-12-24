<?php

declare(strict_types=1);

namespace Maatify\EventLogging\SecuritySignals\Repository\Mysql;

use Maatify\EventLogging\Common\DateTimeFormat;
use Maatify\EventLogging\Common\Repository\Mysql\StatementExecutor;
use Maatify\EventLogging\SecuritySignals\Repository\SecuritySignalsLoggerInterface;
use Maatify\EventLogging\SecuritySignals\DTO\SecuritySignalRecordDTO;
use Maatify\EventLogging\SecuritySignals\Exception\SecuritySignalsStorageException;
use PDO;
use PDOException;
use JsonException;

class SecuritySignalsLoggerMysqlRepository implements SecuritySignalsLoggerInterface
{
    public function __construct(
        private readonly PDO $pdo
    ) {
    }

    public function write(SecuritySignalRecordDTO $record): void
    {
        $sql = <<<SQL
            INSERT INTO maa_event_logging_security_signals (
                event_id,
                actor_type,
                actor_id,
                signal_type,
                severity,
                correlation_id,
                request_id,
                route_name,
                ip_address,
                user_agent,
                metadata,
                occurred_at
            ) VALUES (
                :event_id,
                :actor_type,
                :actor_id,
                :signal_type,
                :severity,
                :correlation_id,
                :request_id,
                :route_name,
                :ip_address,
                :user_agent,
                :metadata,
                :occurred_at
            )
SQL;

        try {
            StatementExecutor::execute($this->pdo, $sql, [
                'event_id' => $record->eventId,
                'actor_type' => $record->actorType,
                'actor_id' => $record->actorId,
                'signal_type' => $record->signalType,
                'severity' => $record->severity,
                'correlation_id' => $record->correlationId,
                'request_id' => $record->requestId,
                'route_name' => $record->routeName,
                'ip_address' => $record->ipAddress,
                'user_agent' => $record->userAgent,
                'metadata' => json_encode($record->metadata, JSON_THROW_ON_ERROR),
                'occurred_at' => DateTimeFormat::toUtcStorage($record->occurredAt),
            ]);
        } catch (PDOException | JsonException $e) {
            throw new SecuritySignalsStorageException(
                message: "Failed to persist security signal record: " . $e->getMessage(),
                previous: $e
            );
        }
    }
}
