<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuditTrail\DTO;

use JsonSerializable;
use Maatify\EventLogging\Common\DTO\ActorCountDTO;
use Maatify\EventLogging\Common\DTO\ValueCountDTO;

/** Totals of the matching audit trail events and their most frequent values. Each list starts with the highest count. */
final readonly class AuditTrailSummaryDTO implements JsonSerializable
{
    /**
     * @param int $events All matching events.
     * @param int $actors Different actors of these events. Actors of one type without an ID count as one.
     * @param list<ValueCountDTO> $topEventKeys
     * @param list<ActorCountDTO> $topActors
     * @param list<ValueCountDTO> $topEntityTypes
     */
    public function __construct(
        public int $events,
        public int $actors,
        public array $topEventKeys,
        public array $topActors,
        public array $topEntityTypes,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'events' => $this->events,
            'actors' => $this->actors,
            'topEventKeys' => $this->topEventKeys,
            'topActors' => $this->topActors,
            'topEntityTypes' => $this->topEntityTypes,
        ];
    }
}
