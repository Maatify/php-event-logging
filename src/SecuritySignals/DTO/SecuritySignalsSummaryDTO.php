<?php

declare(strict_types=1);

namespace Maatify\EventLogging\SecuritySignals\DTO;

use JsonSerializable;
use Maatify\EventLogging\Common\DTO\ActorCountDTO;
use Maatify\EventLogging\Common\DTO\ValueCountDTO;

/** Totals of the matching security signal events and their most frequent values. Each list starts with the highest count. */
final readonly class SecuritySignalsSummaryDTO implements JsonSerializable
{
    /**
     * @param int $events All matching events.
     * @param int $actors Different actors of these events. Actors of one type without an ID count as one.
     * @param list<ValueCountDTO> $topSignalTypes
     * @param list<ValueCountDTO> $topSeverities
     * @param list<ActorCountDTO> $topActors
     * @param list<ValueCountDTO> $topIpAddresses The events without an IP address have the value null.
     */
    public function __construct(
        public int $events,
        public int $actors,
        public array $topSignalTypes,
        public array $topSeverities,
        public array $topActors,
        public array $topIpAddresses,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'events' => $this->events,
            'actors' => $this->actors,
            'topSignalTypes' => $this->topSignalTypes,
            'topSeverities' => $this->topSeverities,
            'topActors' => $this->topActors,
            'topIpAddresses' => $this->topIpAddresses,
        ];
    }
}
