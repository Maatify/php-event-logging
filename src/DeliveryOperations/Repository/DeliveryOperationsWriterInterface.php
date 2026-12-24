<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DeliveryOperations\Repository;

use Maatify\EventLogging\DeliveryOperations\DTO\DeliveryOperationRecordDTO;
use Maatify\EventLogging\DeliveryOperations\Exception\DeliveryOperationsStorageException;

/** Stores delivery operations. Implement it to use another storage. */
interface DeliveryOperationsWriterInterface
{
    /**
     * Stores one event. The recorder catches any failure and reports it.
     *
     * @throws DeliveryOperationsStorageException When the event cannot be stored.
     */
    public function write(DeliveryOperationRecordDTO $dto): void;
}
