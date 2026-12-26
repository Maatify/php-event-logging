<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DeliveryOperations\Repository;

use Maatify\EventLogging\DeliveryOperations\Criteria\DeliveryOperationsCursorDTO;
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

    /**
     * Reads events oldest first, starting after the cursor. Null starts at the oldest event.
     *
     * The query runs while the result is iterated, so a failure also appears there. The result can
     * be iterated only once.
     *
     * An event can be stored after later ones were read. A saved cursor that has passed its position never returns it.
     *
     * @return iterable<DeliveryOperationsViewDTO>
     * @throws DeliveryOperationsStorageException When the database fails or a stored row is invalid.
     */
    public function read(?DeliveryOperationsCursorDTO $cursor, int $limit = 100): iterable;
}
