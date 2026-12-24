<?php

declare(strict_types=1);

namespace Maatify\EventLogging\BehaviorTrace\Command;

use Maatify\EventLogging\BehaviorTrace\Enum\BehaviorTraceActorTypeInterface;
use Maatify\EventLogging\BehaviorTrace\Exception\BehaviorTraceInvalidArgumentException;

/**
 * One behavior trace event to record, as the host supplies it.
 *
 * Behavior trace events describe operational changes, such as create, update and delete. Reads belong to AuditTrail.
 * The recorder shortens long text, redacts metadata under sensitive array keys, and adds the event ID and time.
 */
final readonly class RecordBehaviorTraceCommand
{
    /**
     * @param string $action What was done, such as `customer.update`.
     * @param string|null $entityType Kind of resource that was changed.
     * @param array<mixed>|null $metadata Extra details. Must not contain secrets; redaction finds them only by array
     *     key, not in other values or objects.
     * @throws BehaviorTraceInvalidArgumentException When the action is blank, or an ID is below 1.
     */
    public function __construct(
        public string $action,
        public BehaviorTraceActorTypeInterface|string $actorType,
        public ?int $actorId = null,
        public ?string $entityType = null,
        public ?int $entityId = null,
        public ?string $correlationId = null,
        public ?string $requestId = null,
        public ?string $routeName = null,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
        public ?array $metadata = null,
    ) {
        if (trim($this->action) === '') {
            throw new BehaviorTraceInvalidArgumentException('Behavior trace action must not be empty.');
        }
        foreach (['actorId' => $this->actorId, 'entityId' => $this->entityId] as $field => $value) {
            if ($value !== null && $value < 1) {
                throw new BehaviorTraceInvalidArgumentException(sprintf('Behavior trace %s must be a positive integer when provided.', $field));
            }
        }
    }
}
