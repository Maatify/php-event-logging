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
     * Counts and events are separate reads. Call it inside your own transaction when they must agree. An exception
     * from the host policy is not translated.
     *
     * @throws BehaviorTraceStorageException When the database fails or a stored row is invalid.
     * @throws BehaviorTraceAdminQueryExecutionException When the pagination library rejects the query.
     */
    public function paginate(BehaviorTraceAdminQueryRequestDTO $request): BehaviorTraceAdminPageResultDTO;
}
