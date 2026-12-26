<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuthoritativeAudit\DTO;

use DateTimeImmutable;
use Maatify\EventLogging\Common\DateTimeFormat;

/**
 * One authoritative audit event ready for the outbox.
 *
 * The recorder normalized the text and limited it to the column sizes. The payload is what the host supplied.
 */
final readonly class AuthoritativeAuditOutboxWriteDTO implements \JsonSerializable
{
    /**
     * @param array<mixed> $payload
     */
    public function __construct(
        public string $eventId,
        public string $actorType,
        public ?string $actorId,
        public string $action,
        public string $targetType,
        public ?string $targetId,
        public string $riskLevel,
        public array $payload,
        public string $correlationId,
        public DateTimeImmutable $createdAt,
    ) {}
    /**
     * The date uses ISO 8601 with microseconds and offset.
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): mixed
    {
        return [
            'eventId' => $this->eventId,
            'actorType' => $this->actorType,
            'actorId' => $this->actorId,
            'action' => $this->action,
            'targetType' => $this->targetType,
            'targetId' => $this->targetId,
            'riskLevel' => $this->riskLevel,
            'payload' => $this->payload,
            'correlationId' => $this->correlationId,
            'createdAt' => $this->createdAt->format(DateTimeFormat::SERIALIZED),
        ];
    }

}
