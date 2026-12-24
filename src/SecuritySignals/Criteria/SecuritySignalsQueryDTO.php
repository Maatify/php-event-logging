<?php

declare(strict_types=1);

namespace Maatify\EventLogging\SecuritySignals\Criteria;

use Maatify\EventLogging\SecuritySignals\Exception\SecuritySignalsInvalidArgumentException;
use Maatify\EventLogging\Common\DateTimeFormat;

final readonly class SecuritySignalsQueryDTO implements \JsonSerializable
{
    /**
     * @param int $limit Page size; the MySQL adapter raises values below 1 to 1.
     *
     * @throws SecuritySignalsInvalidArgumentException When only one of the two cursor values is given.
     */
    public function __construct(
        public ?\DateTimeImmutable $after = null,
        public ?\DateTimeImmutable $before = null,
        public ?string $actorType = null,
        public ?int $actorId = null,
        public ?string $signalType = null,
        public ?string $severity = null,
        public ?string $requestId = null,
        public ?string $correlationId = null,
        public ?\DateTimeImmutable $cursorOccurredAt = null,
        public ?int $cursorId = null,
        public int $limit = 50,
    ) {
        if (($this->cursorOccurredAt === null) !== ($this->cursorId === null)) {
            throw SecuritySignalsInvalidArgumentException::incompleteCursor();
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
            'signalType' => $this->signalType,
            'severity' => $this->severity,
            'requestId' => $this->requestId,
            'correlationId' => $this->correlationId,
            'cursorOccurredAt' => $this->cursorOccurredAt?->format(DateTimeFormat::SERIALIZED),
            'cursorId' => $this->cursorId,
            'limit' => $this->limit,
        ];
    }
}
