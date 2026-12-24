<?php

declare(strict_types=1);

namespace Maatify\EventLogging\BehaviorTrace\Repository;

use Maatify\EventLogging\BehaviorTrace\Criteria\BehaviorTraceCursorDTO;
use Maatify\EventLogging\BehaviorTrace\DTO\BehaviorTraceEventDTO;
use Maatify\EventLogging\BehaviorTrace\Criteria\BehaviorTraceQueryDTO;
use Maatify\EventLogging\BehaviorTrace\Exception\BehaviorTraceStorageException;

/** Reads behavior trace events by cursor. */
interface BehaviorTraceQueryInterface
{
    /**
     * Returns the matching events, newest first, up to the limit of the query. An exception from the host policy
     * reaches the caller unchanged.
     *
     * @return array<BehaviorTraceEventDTO>
     * @throws BehaviorTraceStorageException When the database fails or a stored row is invalid.
     */
    public function find(BehaviorTraceQueryDTO $query): array;

    /**
     * Reads events oldest first, starting after the cursor. Null starts at the oldest event.
     *
     * The query runs while the result is iterated, so a failure also appears there. An exception from the host policy
     * reaches the caller unchanged.
     *
     * @return iterable<BehaviorTraceEventDTO>
     * @throws BehaviorTraceStorageException When the database fails or a stored row is invalid.
     */
    public function read(?BehaviorTraceCursorDTO $cursor, int $limit = 100): iterable;
}
