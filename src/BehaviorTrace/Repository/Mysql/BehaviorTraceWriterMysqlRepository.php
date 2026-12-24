<?php

declare(strict_types=1);

namespace Maatify\EventLogging\BehaviorTrace\Repository\Mysql;

use Maatify\EventLogging\Common\DateTimeFormat;
use Maatify\EventLogging\Common\MetadataEncoder;
use Maatify\EventLogging\Common\Repository\Mysql\StatementExecutor;
use Maatify\EventLogging\BehaviorTrace\Repository\BehaviorTraceWriterInterface;
use Maatify\EventLogging\BehaviorTrace\DTO\BehaviorTraceRecordDTO;
use Maatify\EventLogging\BehaviorTrace\Exception\BehaviorTraceStorageException;
use PDO;
use PDOException;
use JsonException;

/** Writes behavior trace events to the MySQL table `maa_event_logging_behavior_trace`. */
final class BehaviorTraceWriterMysqlRepository implements BehaviorTraceWriterInterface
{
    private const TABLE_NAME = 'maa_event_logging_behavior_trace';

    public function __construct(
        private readonly PDO $pdo,
    ) {}

    /**
     * Inserts one row on the given connection. It never starts, commits or rolls back a transaction.
     *
     * @throws BehaviorTraceStorageException When the row cannot be inserted or its JSON cannot be encoded.
     */
    public function write(BehaviorTraceRecordDTO $dto): void
    {
        $sql = sprintf(
            'INSERT INTO %s (
                event_id,
                action,
                entity_type,
                entity_id,
                actor_type,
                actor_id,
                correlation_id,
                request_id,
                route_name,
                ip_address,
                user_agent,
                metadata,
                occurred_at
            ) VALUES (
                :event_id,
                :action,
                :entity_type,
                :entity_id,
                :actor_type,
                :actor_id,
                :correlation_id,
                :request_id,
                :route_name,
                :ip_address,
                :user_agent,
                :metadata,
                :occurred_at
            )',
            self::TABLE_NAME,
        );

        try {
            $metadataJson = $dto->metadata ? MetadataEncoder::encode($dto->metadata) : '{}';

            StatementExecutor::execute($this->pdo, $sql, [
                ':event_id' => $dto->eventId,
                ':action' => $dto->action,
                ':entity_type' => $dto->entityType,
                ':entity_id' => $dto->entityId,
                ':actor_type' => $dto->actorType,
                ':actor_id' => $dto->actorId,
                ':correlation_id' => $dto->correlationId,
                ':request_id' => $dto->requestId,
                ':route_name' => $dto->routeName,
                ':ip_address' => $dto->ipAddress,
                ':user_agent' => $dto->userAgent,
                ':metadata' => $metadataJson,
                ':occurred_at' => DateTimeFormat::toUtcStorage($dto->occurredAt),
            ]);
        } catch (PDOException $e) {
            throw new BehaviorTraceStorageException('Failed to write behavior trace: ' . $e->getMessage(), 0, $e);
        } catch (JsonException $e) {
            throw new BehaviorTraceStorageException('Failed to encode metadata: ' . $e->getMessage(), 0, $e);
        }
    }
}
