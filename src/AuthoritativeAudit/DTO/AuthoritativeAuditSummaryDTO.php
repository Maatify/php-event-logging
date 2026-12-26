<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuthoritativeAudit\DTO;

use JsonSerializable;
use Maatify\EventLogging\Common\DTO\ActorCountDTO;
use Maatify\EventLogging\Common\DTO\ValueCountDTO;

/** Totals of the matching authoritative audit events and their most frequent values. Each list starts with the highest count. */
final readonly class AuthoritativeAuditSummaryDTO implements JsonSerializable
{
    /**
     * @param int $events All matching events.
     * @param int $actors Different actors of these events. Actors of one type without an ID count as one.
     * @param list<ValueCountDTO> $topActions
     * @param list<ValueCountDTO> $topRiskLevels
     * @param list<ActorCountDTO> $topActors
     * @param list<ValueCountDTO> $topTargetTypes
     */
    public function __construct(
        public int $events,
        public int $actors,
        public array $topActions,
        public array $topRiskLevels,
        public array $topActors,
        public array $topTargetTypes,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'events' => $this->events,
            'actors' => $this->actors,
            'topActions' => $this->topActions,
            'topRiskLevels' => $this->topRiskLevels,
            'topActors' => $this->topActors,
            'topTargetTypes' => $this->topTargetTypes,
        ];
    }
}
