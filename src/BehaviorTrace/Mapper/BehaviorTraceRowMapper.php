<?php

declare(strict_types=1);

namespace Maatify\EventLogging\BehaviorTrace\Mapper;

use Maatify\EventLogging\BehaviorTrace\DTO\BehaviorTraceViewDTO;
use Maatify\EventLogging\Common\Repository\Mysql\RowReader;
use Maatify\EventLogging\Exception\RowHydrationException;

/**
 * Turns a stored row into {@see BehaviorTraceViewDTO}.
 *
 * @internal
 */
final class BehaviorTraceRowMapper
{
    /** Every column that `map()` reads. */
    public const string COLUMNS = 'id, event_id, actor_type, actor_id, action, entity_type, entity_id, '
        . 'metadata, correlation_id, request_id, route_name, ip_address, user_agent, occurred_at';

    /**
     * @param array<string, mixed> $row
     *
     * @throws RowHydrationException When a column that the schema requires is missing or invalid.
     */
    public function map(array $row): BehaviorTraceViewDTO
    {
        $reader = new RowReader($row);

        return new BehaviorTraceViewDTO(
            id: $reader->requiredInt('id'),
            eventId: $reader->requiredString('event_id'),
            action: $reader->requiredString('action'),
            entityType: $reader->nullableString('entity_type'),
            entityId: $reader->nullableId('entity_id'),
            actorType: $reader->requiredString('actor_type'),
            actorId: $reader->nullableId('actor_id'),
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
