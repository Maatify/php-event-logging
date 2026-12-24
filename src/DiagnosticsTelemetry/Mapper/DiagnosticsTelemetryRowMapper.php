<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DiagnosticsTelemetry\Mapper;

use Maatify\EventLogging\DiagnosticsTelemetry\Service\DiagnosticsTelemetryPolicyInterface;
use Maatify\EventLogging\DiagnosticsTelemetry\DTO\DiagnosticsTelemetryContextDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\DTO\DiagnosticsTelemetryEventDTO;
use Maatify\EventLogging\Common\Repository\Mysql\RowReader;
use Maatify\EventLogging\Exception\RowHydrationException;

/**
 * Turns a stored row into {@see DiagnosticsTelemetryEventDTO}. The policy converts the stored actor type and severity
 * to objects.
 *
 * @internal
 */
final class DiagnosticsTelemetryRowMapper
{
    public function __construct(
        private readonly DiagnosticsTelemetryPolicyInterface $policy,
    ) {}

    /**
     * @param array<string, mixed> $row
     *
     * @throws RowHydrationException When a column that the schema requires is missing or invalid.
     */
    public function map(array $row): DiagnosticsTelemetryEventDTO
    {
        $reader = new RowReader($row);

        return new DiagnosticsTelemetryEventDTO(
            id: $reader->requiredInt('id'),
            eventId: $reader->requiredString('event_id'),
            eventKey: $reader->requiredString('event_key'),
            severity: $this->policy->normalizeSeverity($reader->requiredString('severity')),
            context: new DiagnosticsTelemetryContextDTO(
                actorType: $this->policy->normalizeActorType($reader->requiredString('actor_type')),
                actorId: $reader->nullableInt('actor_id'),
                correlationId: $reader->nullableString('correlation_id'),
                requestId: $reader->nullableString('request_id'),
                routeName: $reader->nullableString('route_name'),
                ipAddress: $reader->nullableString('ip_address'),
                userAgent: $reader->nullableString('user_agent'),
                occurredAt: $reader->requiredDate('occurred_at'),
            ),
            durationMs: $reader->nullableInt('duration_ms'),
            metadata: $reader->jsonArray('metadata'),
        );
    }
}
