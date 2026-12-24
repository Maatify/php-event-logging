<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DiagnosticsTelemetry\Repository\Mysql;

use Maatify\EventLogging\Common\DateTimeFormat;
use Maatify\EventLogging\Common\Repository\Mysql\StatementExecutor;
use Maatify\EventLogging\DiagnosticsTelemetry\Repository\DiagnosticsTelemetryLoggerInterface;
use Maatify\EventLogging\DiagnosticsTelemetry\DTO\DiagnosticsTelemetryEventDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\Exception\DiagnosticsTelemetryStorageException;
use PDO;
use PDOException;
use JsonException;

/** Writes diagnostics telemetry events to the MySQL table `maa_event_logging_diagnostics_telemetry`. */
class DiagnosticsTelemetryLoggerMysqlRepository implements DiagnosticsTelemetryLoggerInterface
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
    public function write(DiagnosticsTelemetryEventDTO $dto): void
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
            $metadataJson = $dto->metadata ? json_encode($dto->metadata, JSON_THROW_ON_ERROR) : null;

            StatementExecutor::execute($this->pdo, $sql, [
                ':event_id' => $dto->eventId,
                ':event_key' => $dto->eventKey,
                ':severity' => $dto->severity->value(),
                ':actor_type' => $dto->context->actorType->value(),
                ':actor_id' => $dto->context->actorId,
                ':correlation_id' => $dto->context->correlationId,
                ':request_id' => $dto->context->requestId,
                ':route_name' => $dto->context->routeName,
                ':ip_address' => $dto->context->ipAddress,
                ':user_agent' => $dto->context->userAgent,
                ':duration_ms' => $dto->durationMs,
                ':metadata' => $metadataJson,
                ':occurred_at' => DateTimeFormat::toUtcStorage($dto->context->occurredAt),
            ]);
        } catch (PDOException $e) {
            throw new DiagnosticsTelemetryStorageException('Failed to write telemetry log: ' . $e->getMessage(), 0, $e);
        } catch (JsonException $e) {
            throw new DiagnosticsTelemetryStorageException('Failed to encode metadata: ' . $e->getMessage(), 0, $e);
        }
    }
}
