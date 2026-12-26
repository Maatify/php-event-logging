<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DeliveryOperations\DTO;

use JsonSerializable;
use Maatify\EventLogging\Common\DTO\ValueCountDTO;

/** Totals of the matching delivery operation events and their most frequent values. Each list starts with the highest count. */
final readonly class DeliveryOperationsSummaryDTO implements JsonSerializable
{
    /**
     * @param int $events All matching events.
     * @param int $actors Different actors of these events. Actors of one type without an ID count as one. An event
     *     without an actor type and ID has no actor.
     * @param list<ValueCountDTO> $topStatuses
     * @param list<DeliveryOperationsChannelStatusCountDTO> $topChannelStatuses
     * @param list<DeliveryOperationsProviderStatusCountDTO> $topProviderStatuses
     * @param list<ValueCountDTO> $topErrorCodes The events without an error code have the value null.
     */
    public function __construct(
        public int $events,
        public int $actors,
        public array $topStatuses,
        public array $topChannelStatuses,
        public array $topProviderStatuses,
        public array $topErrorCodes,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'events' => $this->events,
            'actors' => $this->actors,
            'topStatuses' => $this->topStatuses,
            'topChannelStatuses' => $this->topChannelStatuses,
            'topProviderStatuses' => $this->topProviderStatuses,
            'topErrorCodes' => $this->topErrorCodes,
        ];
    }
}
