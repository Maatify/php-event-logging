<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DiagnosticsTelemetry\Repository\Mysql;

use Maatify\EventLogging\Common\DateTimeFormat;
use Maatify\EventLogging\Common\MetadataEncoder;
use Maatify\EventLogging\Common\Repository\Mysql\StatementExecutor;
use Maatify\EventLogging\DiagnosticsTelemetry\Repository\DiagnosticsTelemetryWriterInterface;
use Maatify\EventLogging\DiagnosticsTelemetry\DTO\DiagnosticsTelemetryRecordDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\Exception\DiagnosticsTelemetryStorageException;
use PDO;
use PDOException;
use JsonException;

/** Writes diagnostics telemetry events to the MySQL table `maa_event_logging_diagnostics_telemetry`. */
final class DiagnosticsTelemetryWriterMysqlRepository implements DiagnosticsTelemetryWriterInterface
{
    private const TABLE_NAME = 'maa_event_logging_diagnostics_telemetry';

    public function __construct(
        private readonly PDO $pdo,
    ) {}

    /**
     * Inserts one row on the given connection. It never starts, commits or rolls back a transaction.
     *
     * @throws DiagnosticsTelemetryStorageException When the row cannot be inserted or its JSON cannot be encoded.
     */
    public function write(DiagnosticsTelemetryRecordDTO $dto): void
    {
        $sql = sprintf(
            'INSERT INTO %s (
                event_id,
                event_key,
                severity,
                actor_type,
                actor_id,
                correlation_id,
                request_id,
                route_name,
                ip_address,
                user_agent,
                duration_ms,
                metadata,
                occurred_at
            ) VALUES (
                :event_id,
                :event_key,
                :severity,
                :actor_type,
                :actor_id,
                :correlation_id,
                :request_id,
                :route_name,
                :ip_address,
                :user_agent,
                :duration_ms,
                :metadata,
                :occurred_at
            )',
            self::TABLE_NAME,
        );

        try {
            $metadataJson = $dto->metadata ? MetadataEncoder::encode($dto->metadata) : '{}';

            StatementExecutor::execute($this->pdo, $sql, [
                ':event_id' => $dto->eventId,
                ':event_key' => $dto->eventKey,
                ':severity' => $dto->severity,
                ':actor_type' => $dto->actorType,
                ':actor_id' => $dto->actorId,
                ':correlation_id' => $dto->correlationId,
                ':request_id' => $dto->requestId,
                ':route_name' => $dto->routeName,
                ':ip_address' => $dto->ipAddress,
                ':user_agent' => $dto->userAgent,
                ':duration_ms' => $dto->durationMs,
                ':metadata' => $metadataJson,
                ':occurred_at' => DateTimeFormat::toUtcStorage($dto->occurredAt),
            ]);
        } catch (PDOException $e) {
            throw new DiagnosticsTelemetryStorageException('Failed to write telemetry log: ' . $e->getMessage(), 0, $e);
        } catch (JsonException $e) {
            throw new DiagnosticsTelemetryStorageException('Failed to encode metadata: ' . $e->getMessage(), 0, $e);
        }
    }
}
