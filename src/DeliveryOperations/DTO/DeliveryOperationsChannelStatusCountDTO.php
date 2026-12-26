<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DeliveryOperations\DTO;

use JsonSerializable;

/** How many events of a report have one status in one channel. */
final readonly class DeliveryOperationsChannelStatusCountDTO implements JsonSerializable
{
    public function __construct(
        public string $channel,
        public string $status,
        public int $events,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'channel' => $this->channel,
            'status' => $this->status,
            'events' => $this->events,
        ];
    }
}
