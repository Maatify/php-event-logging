<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DeliveryOperations\DTO;

use JsonSerializable;

/** How many events of a report have one status at one provider. */
final readonly class DeliveryOperationsProviderStatusCountDTO implements JsonSerializable
{
    /** @param string|null $provider Null counts the events of this status that have no provider. */
    public function __construct(
        public ?string $provider,
        public string $status,
        public int $events,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'provider' => $this->provider,
            'status' => $this->status,
            'events' => $this->events,
        ];
    }
}
