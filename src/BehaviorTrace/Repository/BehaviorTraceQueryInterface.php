<?php

declare(strict_types=1);

namespace Maatify\EventLogging\BehaviorTrace\Repository;

use Maatify\EventLogging\BehaviorTrace\Criteria\BehaviorTraceCursorDTO;
use Maatify\EventLogging\BehaviorTrace\DTO\BehaviorTraceEventDTO;
use Maatify\EventLogging\BehaviorTrace\Criteria\BehaviorTraceQueryDTO;
use Maatify\EventLogging\BehaviorTrace\Exception\BehaviorTraceStorageException;

interface BehaviorTraceQueryInterface
{
    /**
     * @return array<BehaviorTraceEventDTO>
     * @throws BehaviorTraceStorageException
     */
    public function find(BehaviorTraceQueryDTO $query): array;

    /**
     * @param BehaviorTraceCursorDTO|null $cursor
     * @param int $limit
     * @return iterable<BehaviorTraceEventDTO>
     */
    public function read(?BehaviorTraceCursorDTO $cursor, int $limit = 100): iterable;
}
