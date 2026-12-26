<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuthoritativeAudit\Service;

use Maatify\EventLogging\AuthoritativeAudit\Command\RecordAuthoritativeAuditCommand;
use Maatify\EventLogging\AuthoritativeAudit\DTO\AuthoritativeAuditOutboxWriteDTO;
use Maatify\EventLogging\AuthoritativeAudit\Enum\AuthoritativeAuditActorTypeInterface;
use Maatify\EventLogging\AuthoritativeAudit\Enum\AuthoritativeAuditRiskLevelEnum;
use Maatify\EventLogging\AuthoritativeAudit\Exception\AuthoritativeAuditInvalidArgumentException;
use Maatify\EventLogging\AuthoritativeAudit\Exception\AuthoritativeAuditStorageException;
use Maatify\EventLogging\AuthoritativeAudit\Repository\AuthoritativeAuditOutboxWriterInterface;
use Maatify\SharedCommon\Contracts\ClockInterface;
use Ramsey\Uuid\Uuid;

/**
 * Records authoritative audit events and fails closed.
 *
 * Call it inside the database transaction of the audited change, on the same connection. The event is then stored
 * only if the change is, and a failure reaches the caller, who must roll back.
 */
class AuthoritativeAuditRecorder
{
    private const int MAX_ACTOR_TYPE_LENGTH = 32;

    private readonly AuthoritativeAuditPolicyInterface $policy;

    /** @param AuthoritativeAuditPolicyInterface|null $policy Null uses the default policy. */
    public function __construct(
        private readonly AuthoritativeAuditOutboxWriterInterface $writer,
        private readonly ClockInterface $clock,
        ?AuthoritativeAuditPolicyInterface $policy = null,
    ) {
        $this->policy = $policy ?? new AuthoritativeAuditDefaultPolicy();
    }

    /**
     * Records one event from separate arguments. {@see RecordAuthoritativeAuditCommand} describes them.
     *
     * @param array<mixed> $payload
     * @throws AuthoritativeAuditStorageException When the event cannot be stored.
     * @throws AuthoritativeAuditInvalidArgumentException When a value is not valid.
     */
    public function record(
        string $action,
        AuthoritativeAuditRiskLevelEnum|string $riskLevel,
        AuthoritativeAuditActorTypeInterface|string $actorType,
        int|string|null $actorId,
        string $targetType,
        int|string|null $targetId,
        array $payload,
        string $correlationId,
    ): void {
        $this->recordCommand(new RecordAuthoritativeAuditCommand(
            action: $action,
            riskLevel: $riskLevel,
            actorType: $actorType,
            actorId: $actorId,
            targetType: $targetType,
            targetId: $targetId,
            payload: $payload,
            correlationId: $correlationId,
        ));
    }

    /**
     * Assigns the event ID and time, and writes the event to the outbox.
     *
     * The payload is stored as given. An exception from a custom policy, writer or clock reaches the caller
     * unchanged. Long action, target type and correlation ID values are cut to their column size.
     *
     * @throws AuthoritativeAuditStorageException When the event cannot be stored.
     * @throws AuthoritativeAuditInvalidArgumentException When the policy rejects the payload, the risk level is not
     *     supported, or the actor type is blank or longer than 32 characters.
     */
    public function recordCommand(RecordAuthoritativeAuditCommand $command): void
    {
        if (!$this->policy->validatePayload($command->payload)) {
            throw new AuthoritativeAuditInvalidArgumentException('AuthoritativeAudit payload validation failed: Secrets detected or invalid content.');
        }

        $riskLevelStr = $this->riskLevel($command->riskLevel);
        $normalizedActorType = $this->actorType($command->actorType);

        $dto = new AuthoritativeAuditOutboxWriteDTO(
            eventId: Uuid::uuid4()->toString(),
            actorType: $normalizedActorType,
            actorId: $command->actorId,
            action: $this->truncateString($command->action, 128),
            targetType: $this->truncateString($command->targetType, 64),
            targetId: $command->targetId,
            riskLevel: $riskLevelStr,
            payload: $command->payload,
            correlationId: $this->truncateString($command->correlationId, 36),
            createdAt: $this->clock->now(),
        );

        $this->writer->write($dto);
    }

    /** @throws AuthoritativeAuditInvalidArgumentException When the value is not a supported risk level. */
    private function riskLevel(AuthoritativeAuditRiskLevelEnum|string $riskLevel): string
    {
        if (is_string($riskLevel)) {
            $riskLevel = AuthoritativeAuditRiskLevelEnum::tryFrom(strtoupper($riskLevel))
                ?? throw new AuthoritativeAuditInvalidArgumentException('Authoritative audit risk level must be LOW, MEDIUM, HIGH or CRITICAL.');
        }

        return $riskLevel->value;
    }

    /** @throws AuthoritativeAuditInvalidArgumentException When the normalized value is empty or exceeds its column. */
    private function actorType(AuthoritativeAuditActorTypeInterface|string $actorType): string
    {
        $normalized = $this->policy->normalizeActorType($actorType);
        if (trim($normalized) === '' || mb_strlen($normalized, 'UTF-8') > self::MAX_ACTOR_TYPE_LENGTH) {
            throw new AuthoritativeAuditInvalidArgumentException('Authoritative audit actor type must have 1 to 32 characters.');
        }

        return $normalized;
    }

    /**
     * Cuts by characters. Invalid UTF-8 past the limit is cut off with the rest; what remains is not repaired, and
     * MySQL in strict SQL mode rejects it.
     */
    private function truncateString(string $value, int $limit): string
    {
        return mb_strlen($value, 'UTF-8') > $limit ? mb_substr($value, 0, $limit, 'UTF-8') : $value;
    }
}
