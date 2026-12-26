<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuditTrail\Mapper;

use Maatify\EventLogging\AuditTrail\DTO\AuditTrailViewDTO;
use Maatify\EventLogging\Common\Repository\Mysql\RowReader;
use Maatify\EventLogging\Exception\RowHydrationException;

/**
 * Turns a stored row into {@see AuditTrailViewDTO}.
 *
 * @internal
 */
final class AuditTrailRowMapper
{
    /** Every column that `map()` reads. */
    public const string COLUMNS = 'id, event_id, actor_type, actor_id, event_key, entity_type, entity_id, '
        . 'subject_type, subject_id, referrer_route_name, referrer_path, referrer_host, '
        . 'correlation_id, request_id, route_name, ip_address, user_agent, metadata, occurred_at';

    /**
     * @param array<string, mixed> $row
     *
     * @throws RowHydrationException When a column that the schema requires is missing or invalid.
     */
    public function map(array $row): AuditTrailViewDTO
    {
        $reader = new RowReader($row);

        return new AuditTrailViewDTO(
            id: $reader->requiredInt('id'),
            eventId: $reader->requiredString('event_id'),
            actorType: $reader->requiredString('actor_type'),
            actorId: $reader->nullableId('actor_id'),
            eventKey: $reader->requiredString('event_key'),
            entityType: $reader->requiredString('entity_type'),
            entityId: $reader->nullableId('entity_id'),
            subjectType: $reader->nullableString('subject_type'),
            subjectId: $reader->nullableId('subject_id'),
            referrerRouteName: $reader->nullableString('referrer_route_name'),
            referrerPath: $reader->nullableString('referrer_path'),
            referrerHost: $reader->nullableString('referrer_host'),
            correlationId: $reader->nullableString('correlation_id'),
            requestId: $reader->nullableString('request_id'),
            routeName: $reader->nullableString('route_name'),
            ipAddress: $reader->nullableString('ip_address'),
            userAgent: $reader->nullableString('user_agent'),
            metadata: $reader->jsonArray('metadata'),
            occurredAt: $reader->requiredDate('occurred_at'),
        );
    }
}
