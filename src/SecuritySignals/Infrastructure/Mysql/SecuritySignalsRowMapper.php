<?php

declare(strict_types=1);

namespace Maatify\EventLogging\SecuritySignals\Infrastructure\Mysql;

use Maatify\EventLogging\SecuritySignals\DTO\SecuritySignalsViewDTO;
use Maatify\EventLogging\Common\Mysql\RowReader;
use Maatify\EventLogging\Exception\RowHydrationException;

/** @internal */
final class SecuritySignalsRowMapper
{
    /**
     * @param array<string, mixed> $row
     *
     * @throws RowHydrationException When a column that the schema requires is missing or invalid.
     */
    public function map(array $row): SecuritySignalsViewDTO
    {
        $reader = new RowReader($row);

        return new SecuritySignalsViewDTO(
            id: $reader->requiredInt('id'),
            eventId: $reader->requiredString('event_id'),
            actorType: $reader->requiredString('actor_type'),
            actorId: $reader->nullableInt('actor_id'),
            signalType: $reader->requiredString('signal_type'),
            severity: $reader->requiredString('severity'),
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
