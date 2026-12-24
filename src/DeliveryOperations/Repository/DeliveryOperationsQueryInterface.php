<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DeliveryOperations\Repository;

use Maatify\EventLogging\DeliveryOperations\Criteria\DeliveryOperationsQueryDTO;
use Maatify\EventLogging\DeliveryOperations\DTO\DeliveryOperationsViewDTO;
use Maatify\EventLogging\DeliveryOperations\Exception\DeliveryOperationsStorageException;

/** Reads delivery operations by cursor. */
interface DeliveryOperationsQueryInterface
{
    /**
     * Returns the matching events, newest first, up to the limit of the query.
     *
     * @return array<DeliveryOperationsViewDTO>
     * @throws DeliveryOperationsStorageException When the database fails or a stored row is invalid.
     */
    public function find(DeliveryOperationsQueryDTO $query): array;
}
