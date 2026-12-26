<?php

declare(strict_types=1);

namespace Maatify\EventLogging\BehaviorTrace\Service;

use Maatify\EventLogging\BehaviorTrace\Criteria\BehaviorTraceAdminQueryRequestDTO;
use Maatify\EventLogging\BehaviorTrace\Criteria\BehaviorTraceCursorDTO;
use Maatify\EventLogging\BehaviorTrace\Criteria\BehaviorTraceQueryDTO;
use Maatify\EventLogging\BehaviorTrace\DTO\BehaviorTraceAdminPageResultDTO;
use Maatify\EventLogging\BehaviorTrace\Repository\BehaviorTraceAdminQueryInterface;
use Maatify\EventLogging\BehaviorTrace\Repository\BehaviorTraceQueryInterface;

/**
 * Reads stored behavior trace events.
 *
 * Use `paginate()` for screens, and `find()` or `read()` for large amounts of events.
 */
final readonly class BehaviorTraceReader implements BehaviorTraceAdminQueryInterface, BehaviorTraceQueryInterface
{
    public function __construct(
        private BehaviorTraceAdminQueryInterface $pages,
        private BehaviorTraceQueryInterface $cursorReads,
    ) {}

    public function paginate(BehaviorTraceAdminQueryRequestDTO $request): BehaviorTraceAdminPageResultDTO
    {
        return $this->pages->paginate($request);
    }

    public function find(BehaviorTraceQueryDTO $query): array
    {
        return $this->cursorReads->find($query);
    }

    public function read(?BehaviorTraceCursorDTO $cursor = null, int $limit = 100): iterable
    {
        return $this->cursorReads->read($cursor, $limit);
    }
}
