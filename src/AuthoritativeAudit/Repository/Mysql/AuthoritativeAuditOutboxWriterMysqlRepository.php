<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuthoritativeAudit\Repository\Mysql;

use Maatify\EventLogging\Common\DateTimeFormat;
use Maatify\EventLogging\Common\MetadataEncoder;
use Maatify\EventLogging\Common\Repository\Mysql\StatementExecutor;
use Maatify\EventLogging\AuthoritativeAudit\Repository\AuthoritativeAuditOutboxWriterInterface;
use Maatify\EventLogging\AuthoritativeAudit\DTO\AuthoritativeAuditOutboxWriteDTO;
use Maatify\EventLogging\AuthoritativeAudit\Exception\AuthoritativeAuditStorageException;
use PDO;
use PDOException;
use JsonException;

/**
 * Writes authoritative audit events to the MySQL table `maa_event_logging_authoritative_audit_outbox`.
 *
 * It also adds each event to `maa_event_logging_authoritative_audit_pending`, where the outbox worker finds it.
 */
final class AuthoritativeAuditOutboxWriterMysqlRepository implements AuthoritativeAuditOutboxWriterInterface
{
    public function __construct(private readonly PDO $pdo) {}

    /**
     * Inserts one row into each table on the given connection. It never starts, commits or rolls back a transaction.
     *
     * @throws AuthoritativeAuditStorageException When a row cannot be inserted or its JSON cannot be encoded.
     */
    public function write(AuthoritativeAuditOutboxWriteDTO $dto): void
    {
        $sql = <<<SQL
            INSERT INTO maa_event_logging_authoritative_audit_outbox (
                event_id,
                actor_type,
                actor_id,
                action,
                target_type,
                target_id,
                risk_level,
                payload,
                correlation_id,
                created_at
            ) VALUES (
                :event_id,
                :actor_type,
                :actor_id,
                :action,
                :target_type,
                :target_id,
                :risk_level,
                :payload,
                :correlation_id,
                :created_at
            )
        SQL;

        try {
            $payloadJson = $dto->payload ? MetadataEncoder::encode($dto->payload) : '{}';

            $createdAt = DateTimeFormat::toUtcStorage($dto->createdAt);

            // The pending row comes first: if the host forgot the transaction and the second insert fails, the worker
            // reports the event as missing instead of never copying a stored one.
            StatementExecutor::execute(
                $this->pdo,
                'INSERT INTO maa_event_logging_authoritative_audit_pending (event_id, created_at) VALUES (:event_id, :created_at)',
                [':event_id' => $dto->eventId, ':created_at' => $createdAt],
            );
            StatementExecutor::execute($this->pdo, $sql, [
                ':event_id' => $dto->eventId,
                ':actor_type' => $dto->actorType,
                ':actor_id' => $dto->actorId,
                ':action' => $dto->action,
                ':target_type' => $dto->targetType,
                ':target_id' => $dto->targetId,
                ':risk_level' => $dto->riskLevel,
                ':payload' => $payloadJson,
                ':correlation_id' => $dto->correlationId,
                ':created_at' => $createdAt,
            ]);
        } catch (PDOException $e) {
            throw new AuthoritativeAuditStorageException('Outbox write failed: ' . $e->getMessage(), 0, $e);
        } catch (JsonException $e) {
            throw new AuthoritativeAuditStorageException('Payload encoding failed: ' . $e->getMessage(), 0, $e);
        }
    }
}
