<?php

declare(strict_types=1);

namespace Maatify\EventLogging\BehaviorTrace\Repository;

use Maatify\EventLogging\BehaviorTrace\DTO\BehaviorTraceAdminPageResultDTO;
use Maatify\EventLogging\BehaviorTrace\Criteria\BehaviorTraceAdminQueryRequestDTO;
use Maatify\EventLogging\BehaviorTrace\Exception\BehaviorTraceAdminQueryExecutionException;
use Maatify\EventLogging\BehaviorTrace\Exception\BehaviorTraceAdminQueryInvalidArgumentException;
use Maatify\EventLogging\BehaviorTrace\Exception\BehaviorTraceStorageException;

/** Reads behavior trace events by page number, with totals. {@see BehaviorTraceQueryInterface} reads them by cursor. */
interface BehaviorTraceAdminQueryInterface
{
    /**
     * Returns one page. Without matches it is an empty first page, and a page after the last one returns the first.
     *
     * Counts and events are separate reads, so concurrent writes can make them disagree. When they must agree, the
     * host must call this in a transaction whose isolation level gives all reads one snapshot, such as `REPEATABLE
     * READ` in MySQL. An open transaction alone does not guarantee that. An exception from the host policy reaches
     * the caller unchanged.
     *
     * @throws BehaviorTraceStorageException When the database fails or a stored row is invalid.
     * @throws BehaviorTraceAdminQueryExecutionException When the pagination library rejects the query.
     */
    public function paginate(BehaviorTraceAdminQueryRequestDTO $request): BehaviorTraceAdminPageResultDTO;
}
