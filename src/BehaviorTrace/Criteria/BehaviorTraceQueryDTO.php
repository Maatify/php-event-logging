<?php

declare(strict_types=1);

namespace Maatify\EventLogging\BehaviorTrace\Criteria;

use Maatify\EventLogging\BehaviorTrace\Exception\BehaviorTraceInvalidArgumentException;
use Maatify\EventLogging\Common\DateTimeFormat;

final readonly class BehaviorTraceQueryDTO implements \JsonSerializable
{
    /**
     * @param int $limit Page size; the MySQL adapter raises values below 1 to 1.
     *
     * @throws BehaviorTraceInvalidArgumentException When only one of the two cursor values is given.
     */
    public function __construct(
        public ?\DateTimeImmutable $after = null,
        public ?\DateTimeImmutable $before = null,
        public ?string $actorType = null,
        public ?int $actorId = null,
        public ?string $entityType = null,
        public ?int $entityId = null,
        public ?string $action = null,
        public ?string $requestId = null,
        public ?string $correlationId = null,
        public ?\DateTimeImmutable $cursorOccurredAt = null,
        public ?int $cursorId = null,
        public int $limit = 50,
    ) {
        if (($this->cursorOccurredAt === null) !== ($this->cursorId === null)) {
            throw BehaviorTraceInvalidArgumentException::incompleteCursor();
        }
    }


    /** @return array<string, mixed> */
    public function jsonSerialize(): mixed
    {
        return [
            'after' => $this->after?->format(DateTimeFormat::SERIALIZED),
            'before' => $this->before?->format(DateTimeFormat::SERIALIZED),
            'actorType' => $this->actorType,
            'actorId' => $this->actorId,
            'entityType' => $this->entityType,
            'entityId' => $this->entityId,
            'action' => $this->action,
            'requestId' => $this->requestId,
            'correlationId' => $this->correlationId,
            'cursorOccurredAt' => $this->cursorOccurredAt?->format(DateTimeFormat::SERIALIZED),
            'cursorId' => $this->cursorId,
            'limit' => $this->limit,
        ];
    }
}
