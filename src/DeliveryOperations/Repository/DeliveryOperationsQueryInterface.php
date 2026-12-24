<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DeliveryOperations\Repository;

use Maatify\EventLogging\DeliveryOperations\Criteria\DeliveryOperationsQueryDTO;
use Maatify\EventLogging\DeliveryOperations\DTO\DeliveryOperationsViewDTO;
use Maatify\EventLogging\DeliveryOperations\Exception\DeliveryOperationsStorageException;

interface DeliveryOperationsQueryInterface
{
    /**
     * @return array<DeliveryOperationsViewDTO>
     * @throws DeliveryOperationsStorageException
     */
    public function find(DeliveryOperationsQueryDTO $query): array;
}
