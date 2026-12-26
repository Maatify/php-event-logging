<?php

declare(strict_types=1);

namespace Maatify\EventLogging\BehaviorTrace\Command;

use Maatify\EventLogging\BehaviorTrace\Enum\BehaviorTraceActorTypeInterface;
use Maatify\EventLogging\BehaviorTrace\Exception\BehaviorTraceInvalidArgumentException;
use Maatify\EventLogging\Common\HostId;

/**
 * One behavior trace event to record, as the host supplies it.
 *
 * Behavior trace events describe operational changes, such as create, update and delete. Reads belong to AuditTrail.
 * The recorder shortens long text, redacts metadata under sensitive array keys, and adds the event ID and time.
 *
 * An ID of the host is an integer from 1, or text of 1 to 64 visible ASCII characters. It is held as text.
 */
final readonly class RecordBehaviorTraceCommand
{
    public ?string $actorId;
    public ?string $entityId;

    /**
     * @param string $action What was done, such as `customer.update`.
     * @param string|null $entityType Kind of resource that was changed.
     * @param array<mixed>|null $metadata Extra details. Must not contain secrets; redaction finds them only by array
     *     key, not in other values or objects.
     * @throws BehaviorTraceInvalidArgumentException When the action is blank, or an ID is not valid.
     */
    public function __construct(
        public string $action,
        public BehaviorTraceActorTypeInterface|string $actorType,
        int|string|null $actorId = null,
        public ?string $entityType = null,
        int|string|null $entityId = null,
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
        foreach (['actorId' => $actorId, 'entityId' => $entityId] as $field => $value) {
            if ($value !== null && ! HostId::isValid($value)) {
                throw new BehaviorTraceInvalidArgumentException(sprintf('Behavior trace %s %s', $field, HostId::RULE));
            }
        }
        $this->actorId = HostId::toText($actorId);
        $this->entityId = HostId::toText($entityId);
    }
}
