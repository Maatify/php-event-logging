<?php

declare(strict_types=1);

namespace Maatify\EventLogging\BehaviorTrace\Mapper;

use Maatify\EventLogging\BehaviorTrace\Service\BehaviorTracePolicyInterface;
use Maatify\EventLogging\BehaviorTrace\DTO\BehaviorTraceContextDTO;
use Maatify\EventLogging\BehaviorTrace\DTO\BehaviorTraceEventDTO;
use Maatify\EventLogging\Common\Repository\Mysql\RowReader;
use Maatify\EventLogging\Exception\RowHydrationException;

/**
 * Turns a stored row into {@see BehaviorTraceEventDTO}. The policy converts the stored actor type to an object.
 *
 * @internal
 */
final class BehaviorTraceRowMapper
{
    public function __construct(
        private readonly BehaviorTracePolicyInterface $policy,
    ) {}

    /**
     * @param array<string, mixed> $row
     *
     * @throws RowHydrationException When a column that the schema requires is missing or invalid.
     */
    public function map(array $row): BehaviorTraceEventDTO
    {
        $reader = new RowReader($row);

        return new BehaviorTraceEventDTO(
            id: $reader->requiredInt('id'),
            eventId: $reader->requiredString('event_id'),
            action: $reader->requiredString('action'),
            entityType: $reader->nullableString('entity_type'),
            entityId: $reader->nullableInt('entity_id'),
            context: new BehaviorTraceContextDTO(
                actorType: $this->policy->normalizeActorType($reader->requiredString('actor_type')),
                actorId: $reader->nullableInt('actor_id'),
                correlationId: $reader->nullableString('correlation_id'),
                requestId: $reader->nullableString('request_id'),
                routeName: $reader->nullableString('route_name'),
                ipAddress: $reader->nullableString('ip_address'),
                userAgent: $reader->nullableString('user_agent'),
                occurredAt: $reader->requiredDate('occurred_at'),
            ),
            metadata: $reader->jsonArray('metadata'),
        );
    }
}
