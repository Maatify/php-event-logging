<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Common\DTO;

use JsonSerializable;

/** How many events of a report belong to one actor. */
final readonly class ActorCountDTO implements JsonSerializable
{
    /**
     * @param string|null $actorType Null counts the events that have no actor type.
     * @param string|null $actorId Null counts the events of this type that have no actor ID.
     */
    public function __construct(
        public ?string $actorType,
        public ?string $actorId,
        public int $events,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'actorType' => $this->actorType,
            'actorId' => $this->actorId,
            'events' => $this->events,
        ];
    }
}
