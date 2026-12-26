<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Common\DTO;

use JsonSerializable;

/** How many events of a report have one value. */
final readonly class ValueCountDTO implements JsonSerializable
{
    /** @param string|null $value Null counts the events that have no value. */
    public function __construct(
        public ?string $value,
        public int $events,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'value' => $this->value,
            'events' => $this->events,
        ];
    }
}
