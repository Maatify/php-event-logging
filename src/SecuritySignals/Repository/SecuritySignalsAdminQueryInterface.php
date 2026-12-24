<?php

declare(strict_types=1);

namespace Maatify\EventLogging\SecuritySignals\Repository;

use Maatify\EventLogging\SecuritySignals\DTO\SecuritySignalsAdminPageResultDTO;
use Maatify\EventLogging\SecuritySignals\Criteria\SecuritySignalsAdminQueryRequestDTO;
use Maatify\EventLogging\SecuritySignals\Exception\SecuritySignalsAdminQueryExecutionException;
use Maatify\EventLogging\SecuritySignals\Exception\SecuritySignalsAdminQueryInvalidArgumentException;
use Maatify\EventLogging\SecuritySignals\Exception\SecuritySignalsStorageException;

/** Reads security signals by page number, with totals. {@see SecuritySignalsQueryInterface} reads them by cursor. */
interface SecuritySignalsAdminQueryInterface
{
    /**
     * Returns one page. Without matches it is an empty first page, and a page after the last one returns the first.
     *
     * Counts and events are separate reads, so concurrent writes can make them disagree. When they must agree, the
     * host must call this in a transaction whose isolation level gives all reads one snapshot, such as `REPEATABLE
     * READ` in MySQL. An open transaction alone does not guarantee that.
     *
     * @throws SecuritySignalsStorageException When the database fails or a stored row is invalid.
     * @throws SecuritySignalsAdminQueryExecutionException When the pagination library rejects the query.
     */
    public function paginate(
        SecuritySignalsAdminQueryRequestDTO $request,
    ): SecuritySignalsAdminPageResultDTO;
}
