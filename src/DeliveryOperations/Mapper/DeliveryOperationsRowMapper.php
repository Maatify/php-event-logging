<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DeliveryOperations\Mapper;

use Maatify\EventLogging\DeliveryOperations\DTO\DeliveryOperationsViewDTO;
use Maatify\EventLogging\Common\Repository\Mysql\RowReader;
use Maatify\EventLogging\Exception\RowHydrationException;

/**
 * Turns a stored row into {@see DeliveryOperationsViewDTO}.
 *
 * @internal
 */
final class DeliveryOperationsRowMapper
{
    /**
     * @param array<string, mixed> $row
     *
     * @throws RowHydrationException When a column that the schema requires is missing or invalid.
     */
    public function map(array $row): DeliveryOperationsViewDTO
    {
        $reader = new RowReader($row);

        return new DeliveryOperationsViewDTO(
            id: $reader->requiredInt('id'),
            eventId: $reader->requiredString('event_id'),
            channel: $reader->requiredString('channel'),
            operationType: $reader->requiredString('operation_type'),
            actorType: $reader->nullableString('actor_type'),
            actorId: $reader->nullableInt('actor_id'),
            targetType: $reader->nullableString('target_type'),
            targetId: $reader->nullableInt('target_id'),
            status: $reader->requiredString('status'),
            attemptNo: $reader->requiredInt('attempt_no'),
            scheduledAt: $reader->nullableDate('scheduled_at'),
            completedAt: $reader->nullableDate('completed_at'),
            correlationId: $reader->nullableString('correlation_id'),
            requestId: $reader->nullableString('request_id'),
            provider: $reader->nullableString('provider'),
            providerMessageId: $reader->nullableString('provider_message_id'),
            errorCode: $reader->nullableString('error_code'),
            errorMessage: $reader->nullableString('error_message'),
            metadata: $reader->jsonArray('metadata'),
            occurredAt: $reader->requiredDate('occurred_at'),
        );
    }
}
