<?php

declare(strict_types=1);

namespace Maatify\EventLogging\SecuritySignals\Repository\Mysql;

use Maatify\EventLogging\Common\DateTimeFormat;
use Maatify\EventLogging\Common\MetadataEncoder;
use Maatify\EventLogging\Common\Repository\Mysql\StatementExecutor;
use Maatify\EventLogging\SecuritySignals\Repository\SecuritySignalsWriterInterface;
use Maatify\EventLogging\SecuritySignals\DTO\SecuritySignalRecordDTO;
use Maatify\EventLogging\SecuritySignals\Exception\SecuritySignalsStorageException;
use PDO;
use PDOException;
use JsonException;

/** Writes security signals to the MySQL table `maa_event_logging_security_signals`. */
final class SecuritySignalsWriterMysqlRepository implements SecuritySignalsWriterInterface
{
    public function __construct(
        private readonly PDO $pdo,
    ) {}

    /**
     * Inserts one row on the given connection. It never starts, commits or rolls back a transaction.
     *
     * @throws SecuritySignalsStorageException When the row cannot be inserted or its JSON cannot be encoded.
     */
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
                'metadata' => MetadataEncoder::encode($record->metadata),
                'occurred_at' => DateTimeFormat::toUtcStorage($record->occurredAt),
            ]);
        } catch (PDOException|JsonException $e) {
            throw new SecuritySignalsStorageException(
                message: "Failed to persist security signal record: " . $e->getMessage(),
                previous: $e,
            );
        }
    }
}
