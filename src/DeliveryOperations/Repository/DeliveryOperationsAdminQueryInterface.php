<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DeliveryOperations\Repository;

use Maatify\EventLogging\DeliveryOperations\DTO\DeliveryOperationsAdminPageResultDTO;
use Maatify\EventLogging\DeliveryOperations\Criteria\DeliveryOperationsAdminQueryRequestDTO;
use Maatify\EventLogging\DeliveryOperations\Exception\DeliveryOperationsStorageException;
use Maatify\EventLogging\DeliveryOperations\Exception\DeliveryOperationsAdminQueryExecutionException;
use Maatify\EventLogging\DeliveryOperations\Exception\DeliveryOperationsAdminQueryInvalidArgumentException;

/**
 * Reads delivery operations by page number, with totals. {@see DeliveryOperationsQueryInterface} reads them by
 * cursor.
 */
interface DeliveryOperationsAdminQueryInterface
{
    /**
     * Returns one page. Without matches it is an empty first page, and a page after the last one returns the first.
     *
     * Counts and events are separate reads, so concurrent writes can make them disagree. When they must agree, the
     * host must call this in a transaction whose isolation level gives all reads one snapshot, such as `REPEATABLE
     * READ` in MySQL. An open transaction alone does not guarantee that.
     *
     * @throws DeliveryOperationsStorageException When the database fails or a stored row is invalid.
     * @throws DeliveryOperationsAdminQueryExecutionException When the pagination library rejects the query.
     */
    public function paginate(DeliveryOperationsAdminQueryRequestDTO $request): DeliveryOperationsAdminPageResultDTO;
}
