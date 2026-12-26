<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuthoritativeAudit\Mapper;

use Maatify\EventLogging\AuthoritativeAudit\DTO\AuthoritativeAuditViewDTO;
use Maatify\EventLogging\Common\Repository\Mysql\RowReader;
use Maatify\EventLogging\Exception\RowHydrationException;

/**
 * Turns a stored row into {@see AuthoritativeAuditViewDTO}.
 *
 * @internal
 */
final class AuthoritativeAuditRowMapper
{
    /**
     * Start of every query that reads events.
     *
     * The subquery keeps `changes` out of the sort. MySQL sorts with all other selected columns, and one payload that is
     * larger than `sort_buffer_size`, 256 KB by default, would make the query fail for every event.
     */
    public const string SELECT = 'SELECT id, event_id, actor_type, actor_id, action, target_type, target_id, risk_level, ip_address, user_agent,'
        . ' correlation_id, occurred_at, (SELECT payload.changes FROM maa_event_logging_authoritative_audit_log payload'
        . ' WHERE payload.id = maa_event_logging_authoritative_audit_log.id) AS changes'
        . ' FROM maa_event_logging_authoritative_audit_log';

    /**
     * @param array<string, mixed> $row
     *
     * @throws RowHydrationException When a column that the schema requires is missing or invalid.
     */
    public function map(array $row): AuthoritativeAuditViewDTO
    {
        $reader = new RowReader($row);

        return new AuthoritativeAuditViewDTO(
            id: $reader->requiredInt('id'),
            eventId: $reader->requiredString('event_id'),
            actorType: $reader->requiredString('actor_type'),
            actorId: $reader->nullableId('actor_id'),
            action: $reader->requiredString('action'),
            targetType: $reader->requiredString('target_type'),
            targetId: $reader->nullableId('target_id'),
            riskLevel: $reader->requiredString('risk_level'),
            ipAddress: $reader->nullableString('ip_address'),
            userAgent: $reader->nullableString('user_agent'),
            correlationId: $reader->nullableString('correlation_id'),
            changes: $reader->jsonArray('changes'),
            occurredAt: $reader->requiredDate('occurred_at'),
        );
    }
}
