<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Common\DTO;

/** Result of one run that moved or deleted old events. */
final readonly class RetentionRunResultDTO implements \JsonSerializable
{
    /**
     * @param int $events Events that this run moved or deleted.
     * @param bool $hasMore Whether older events than the given age are still there, because of the limit or because
     *     another run or transaction holds them.
     */
    public function __construct(
        public int $events,
        public bool $hasMore,
    ) {}

    /** @return array<string, mixed> */
    public function jsonSerialize(): mixed
    {
        return [
            'events' => $this->events,
            'hasMore' => $this->hasMore,
        ];
    }
}
