<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuditTrail\Repository\Mysql;

use Maatify\EventLogging\Common\DateTimeFormat;
use Maatify\EventLogging\Common\MetadataEncoder;
use Maatify\EventLogging\Common\Repository\Mysql\StatementExecutor;
use Maatify\EventLogging\AuditTrail\Repository\AuditTrailWriterInterface;
use Maatify\EventLogging\AuditTrail\DTO\AuditTrailRecordDTO;
use Maatify\EventLogging\AuditTrail\Exception\AuditTrailStorageException;
use PDO;
use PDOException;
use JsonException;

/** Writes audit trail events to the MySQL table `maa_event_logging_audit_trail`. */
final class AuditTrailWriterMysqlRepository implements AuditTrailWriterInterface
{
    public function __construct(
        private readonly PDO $pdo,
    ) {}

    /**
     * Inserts one row on the given connection. It never starts, commits or rolls back a transaction.
     *
     * @throws AuditTrailStorageException When the row cannot be inserted or its JSON cannot be encoded.
     */
    public function write(AuditTrailRecordDTO $record): void
    {
        $sql = <<<SQL
            INSERT INTO maa_event_logging_audit_trail (
                event_id,
                actor_type,
                actor_id,
                event_key,
                entity_type,
                entity_id,
                subject_type,
                subject_id,
                referrer_route_name,
                referrer_path,
                referrer_host,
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
                :event_key,
                :entity_type,
                :entity_id,
                :subject_type,
                :subject_id,
                :referrer_route_name,
                :referrer_path,
                :referrer_host,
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
                'event_key' => $record->eventKey,
                'entity_type' => $record->entityType,
                'entity_id' => $record->entityId,
                'subject_type' => $record->subjectType,
                'subject_id' => $record->subjectId,
                'referrer_route_name' => $record->referrerRouteName,
                'referrer_path' => $record->referrerPath,
                'referrer_host' => $record->referrerHost,
                'correlation_id' => $record->correlationId,
                'request_id' => $record->requestId,
                'route_name' => $record->routeName,
                'ip_address' => $record->ipAddress,
                'user_agent' => $record->userAgent,
                'metadata' => MetadataEncoder::encode($record->metadata),
                'occurred_at' => DateTimeFormat::toUtcStorage($record->occurredAt),
            ]);
        } catch (PDOException|JsonException $e) {
            throw new AuditTrailStorageException(
                message: "Failed to persist audit trail record: " . $e->getMessage(),
                previous: $e,
            );
        }
    }
}
