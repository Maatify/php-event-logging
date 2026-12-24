<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuthoritativeAudit\Command;

use Maatify\EventLogging\AuthoritativeAudit\Enum\AuthoritativeAuditActorTypeInterface;
use Maatify\EventLogging\AuthoritativeAudit\Enum\AuthoritativeAuditRiskLevelEnum;
use Maatify\EventLogging\AuthoritativeAudit\Exception\AuthoritativeAuditInvalidArgumentException;

/**
 * One authoritative audit event to record, as the host supplies it.
 *
 * Authoritative audit events are the record of security and governance changes, such as role assignments. The
 * recorder adds the event ID and time.
 */
final readonly class RecordAuthoritativeAuditCommand
{
    /**
     * @param int|null $targetId Affected resource; null when the target has no numeric ID.
     * @param AuthoritativeAuditRiskLevelEnum|string $riskLevel Checked by the recorder, not here.
     * @param array<mixed> $payload Minimal details of the change. Must not contain secrets; the default policy finds
     *     them only by array key, not in values or objects.
     * @param string $correlationId Connects the event with related logs.
     * @throws AuthoritativeAuditInvalidArgumentException When the action, target type or correlation ID is blank, or
     *     an ID is below 1.
     */
    public function __construct(
        public string $action,
        public string $targetType,
        public ?int $targetId,
        public AuthoritativeAuditRiskLevelEnum|string $riskLevel,
        public AuthoritativeAuditActorTypeInterface|string $actorType,
        public ?int $actorId,
        public array $payload,
        public string $correlationId,
    ) {
        if (trim($this->action) === '') {
            throw new AuthoritativeAuditInvalidArgumentException('Authoritative audit action must not be empty.');
        }
        if (trim($this->targetType) === '') {
            throw new AuthoritativeAuditInvalidArgumentException('Authoritative audit target type must not be empty.');
        }
        if (trim($this->correlationId) === '') {
            throw new AuthoritativeAuditInvalidArgumentException('Authoritative audit correlation id must not be empty.');
        }
        if ($this->targetId !== null && $this->targetId < 1) {
            throw new AuthoritativeAuditInvalidArgumentException('Authoritative audit target id must be a positive integer when provided.');
        }
        if ($this->actorId !== null && $this->actorId < 1) {
            throw new AuthoritativeAuditInvalidArgumentException('Authoritative audit actor id must be a positive integer when provided.');
        }
    }
}
