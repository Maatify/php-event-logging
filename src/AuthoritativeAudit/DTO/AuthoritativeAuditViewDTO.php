<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuthoritativeAudit\DTO;

use Maatify\EventLogging\Common\DateTimeFormat;

/** One stored authoritative audit event. It comes from the log table, not from the outbox. */
final readonly class AuthoritativeAuditViewDTO implements \JsonSerializable
{
    /**
     * @param array<mixed>|null $changes Null when nothing was stored or the stored value is not a JSON object or
     *     list.
     */
    public function __construct(
        public int $id,
        public string $eventId,
        public string $actorType,
        public ?string $actorId,
        public string $action,
        public string $targetType,
        public ?string $targetId,
        public string $riskLevel,
        public ?string $ipAddress,
        public ?string $userAgent,
        public ?string $correlationId,
        public ?array $changes,
        public \DateTimeImmutable $occurredAt,
    ) {}

    /**
     * Dates use ISO 8601 with microseconds and offset.
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): mixed
    {
        return [
            'id' => $this->id,
            'eventId' => $this->eventId,
            'actorType' => $this->actorType,
            'actorId' => $this->actorId,
            'action' => $this->action,
            'targetType' => $this->targetType,
            'targetId' => $this->targetId,
            'riskLevel' => $this->riskLevel,
            'ipAddress' => $this->ipAddress,
            'userAgent' => $this->userAgent,
            'correlationId' => $this->correlationId,
            'changes' => $this->changes,
            'occurredAt' => $this->occurredAt->format(DateTimeFormat::SERIALIZED),
        ];
    }
}
