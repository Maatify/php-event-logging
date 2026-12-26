<?php

declare(strict_types=1);

namespace Maatify\EventLogging\BehaviorTrace\DTO;

use ArrayIterator;
use IteratorAggregate;
use JsonSerializable;

/**
 * One admin page of behavior trace events with its totals. Iterating it yields the events of the page.
 *
 * @implements IteratorAggregate<int, BehaviorTraceViewDTO>
 */
final readonly class BehaviorTraceAdminPageResultDTO implements IteratorAggregate, JsonSerializable
{
    /**
     * @param list<BehaviorTraceViewDTO> $items
     * @param int $page Page that was returned, after normalization.
     * @param int $perPage Page size that was used, after normalization.
     * @param int $total All events in the table, without filters. With the archive, those of both tables.
     * @param int $filtered Events that match the filters.
     * @param int $totalPages Pages of matching events.
     */
    public function __construct(
        public array $items,
        public int $page,
        public int $perPage,
        public int $total,
        public int $filtered,
        public int $totalPages,
        public bool $hasNext,
        public bool $hasPrevious,
        public string $sortBy,
        public string $sortDirection,
    ) {}

    /**
     * @return ArrayIterator<int, BehaviorTraceViewDTO>
     */
    public function getIterator(): ArrayIterator
    {
        return new ArrayIterator($this->items);
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'items' => $this->items,
            'page' => $this->page,
            'perPage' => $this->perPage,
            'total' => $this->total,
            'filtered' => $this->filtered,
            'totalPages' => $this->totalPages,
            'hasNext' => $this->hasNext,
            'hasPrevious' => $this->hasPrevious,
            'sortBy' => $this->sortBy,
            'sortDirection' => $this->sortDirection,
        ];
    }
}
