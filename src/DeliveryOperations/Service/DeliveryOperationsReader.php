<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DeliveryOperations\Service;

use Maatify\EventLogging\DeliveryOperations\Criteria\DeliveryOperationsAdminQueryRequestDTO;
use Maatify\EventLogging\DeliveryOperations\Criteria\DeliveryOperationsCursorDTO;
use Maatify\EventLogging\DeliveryOperations\Criteria\DeliveryOperationsQueryDTO;
use Maatify\EventLogging\DeliveryOperations\DTO\DeliveryOperationsAdminPageResultDTO;
use Maatify\EventLogging\DeliveryOperations\Repository\DeliveryOperationsAdminQueryInterface;
use Maatify\EventLogging\DeliveryOperations\Repository\DeliveryOperationsQueryInterface;

/**
 * Reads stored delivery operation events.
 *
 * Use `paginate()` for screens, and `find()` or `read()` for large amounts of events.
 */
final readonly class DeliveryOperationsReader implements DeliveryOperationsAdminQueryInterface, DeliveryOperationsQueryInterface
{
    public function __construct(
        private DeliveryOperationsAdminQueryInterface $pages,
        private DeliveryOperationsQueryInterface $cursorReads,
    ) {}

    public function paginate(DeliveryOperationsAdminQueryRequestDTO $request): DeliveryOperationsAdminPageResultDTO
    {
        return $this->pages->paginate($request);
    }

    public function find(DeliveryOperationsQueryDTO $query): array
    {
        return $this->cursorReads->find($query);
    }

    public function read(?DeliveryOperationsCursorDTO $cursor = null, int $limit = 100): iterable
    {
        return $this->cursorReads->read($cursor, $limit);
    }
}
