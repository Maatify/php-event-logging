<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuditTrail\Command;

use Maatify\EventLogging\AuditTrail\Enum\AuditTrailActorTypeEnum;
use Maatify\EventLogging\AuditTrail\Exception\AuditTrailInvalidArgumentException;

/**
 * One audit trail event to record, as the host supplies it.
 *
 * Audit trail events answer who viewed, searched or exported which data. The recorder shortens long text, redacts
 * metadata under sensitive array keys, and adds the event ID and time.
 */
final readonly class RecordAuditTrailCommand
{
    /**
     * @param string $eventKey What happened, such as `customer.export`.
     * @param string $entityType Kind of resource that was accessed.
     * @param string|null $subjectType Kind of person or record whose data was accessed, when it differs from the
     *     entity.
     * @param array<string, mixed>|null $metadata Extra details. Must not contain secrets; redaction finds them only
     *     by array key, not in other values or objects.
     * @param string|null $referrerPath Path or URL that led here. Only its path is recorded.
     * @throws AuditTrailInvalidArgumentException When the event key or entity type is blank, or an ID is below 1.
     */
    public function __construct(
        public string $eventKey,
        public string|AuditTrailActorTypeEnum $actorType,
        public ?int $actorId,
        public string $entityType,
        public ?int $entityId,
        public ?string $subjectType = null,
        public ?int $subjectId = null,
        public ?array $metadata = null,
        public ?string $referrerRouteName = null,
        public ?string $referrerPath = null,
        public ?string $referrerHost = null,
        public ?string $correlationId = null,
        public ?string $requestId = null,
        public ?string $routeName = null,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {
        if (trim($this->eventKey) === '') {
            throw new AuditTrailInvalidArgumentException('Audit trail event key must not be empty.');
        }
        if (trim($this->entityType) === '') {
            throw new AuditTrailInvalidArgumentException('Audit trail entity type must not be empty.');
        }
        foreach (['actorId' => $this->actorId, 'entityId' => $this->entityId, 'subjectId' => $this->subjectId] as $field => $value) {
            if ($value !== null && $value < 1) {
                throw new AuditTrailInvalidArgumentException(sprintf('Audit trail %s must be a positive integer when provided.', $field));
            }
        }
    }
}
