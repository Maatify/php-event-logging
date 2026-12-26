<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuditTrail\Command;

use Maatify\EventLogging\AuditTrail\Enum\AuditTrailActorTypeEnum;
use Maatify\EventLogging\AuditTrail\Exception\AuditTrailInvalidArgumentException;
use Maatify\EventLogging\Common\HostId;

/**
 * One audit trail event to record, as the host supplies it.
 *
 * Audit trail events answer who viewed, searched or exported which data. The recorder shortens long text, redacts
 * metadata under sensitive array keys, and adds the event ID and time.
 *
 * An ID of the host is an integer from 1, or text of 1 to 64 visible ASCII characters. It is held as text.
 */
final readonly class RecordAuditTrailCommand
{
    public ?string $actorId;
    public ?string $entityId;
    public ?string $subjectId;

    /**
     * @param string $eventKey What happened, such as `customer.export`.
     * @param string $entityType Kind of resource that was accessed.
     * @param string|null $subjectType Kind of person or record whose data was accessed, when it differs from the
     *     entity.
     * @param array<string, mixed>|null $metadata Extra details. Must not contain secrets; redaction finds them only
     *     by array key, not in other values or objects.
     * @param string|null $referrerPath Path or URL that led here. Only its path is recorded.
     * @throws AuditTrailInvalidArgumentException When the event key or entity type is blank, or an ID is not valid.
     */
    public function __construct(
        public string $eventKey,
        public string|AuditTrailActorTypeEnum $actorType,
        int|string|null $actorId,
        public string $entityType,
        int|string|null $entityId,
        public ?string $subjectType = null,
        int|string|null $subjectId = null,
        public ?array $metadata = null,
        public ?string $correlationId = null,
        public ?string $requestId = null,
        public ?string $routeName = null,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
        public ?string $referrerRouteName = null,
        public ?string $referrerPath = null,
        public ?string $referrerHost = null,
    ) {
        if (trim($this->eventKey) === '') {
            throw new AuditTrailInvalidArgumentException('Audit trail event key must not be empty.');
        }
        if (trim($this->entityType) === '') {
            throw new AuditTrailInvalidArgumentException('Audit trail entity type must not be empty.');
        }
        foreach (['actorId' => $actorId, 'entityId' => $entityId, 'subjectId' => $subjectId] as $field => $value) {
            if ($value !== null && ! HostId::isValid($value)) {
                throw new AuditTrailInvalidArgumentException(sprintf('Audit trail %s %s', $field, HostId::RULE));
            }
        }
        $this->actorId = HostId::toText($actorId);
        $this->entityId = HostId::toText($entityId);
        $this->subjectId = HostId::toText($subjectId);
    }
}
