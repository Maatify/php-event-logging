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
     * Counts and events are separate reads. Call it inside your own transaction when they must agree.
     *
     * @throws DeliveryOperationsStorageException When the database fails or a stored row is invalid.
     * @throws DeliveryOperationsAdminQueryExecutionException When the pagination library rejects the query.
     */
    public function paginate(DeliveryOperationsAdminQueryRequestDTO $request): DeliveryOperationsAdminPageResultDTO;
}
