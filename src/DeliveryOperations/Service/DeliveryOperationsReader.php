<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DeliveryOperations\Service;

use DateTimeZone;
use Maatify\EventLogging\Common\Enum\TrendIntervalEnum;
use Maatify\EventLogging\DeliveryOperations\Criteria\DeliveryOperationsAdminQueryRequestDTO;
use Maatify\EventLogging\DeliveryOperations\Criteria\DeliveryOperationsCursorDTO;
use Maatify\EventLogging\DeliveryOperations\Criteria\DeliveryOperationsQueryDTO;
use Maatify\EventLogging\DeliveryOperations\DTO\DeliveryOperationsAdminPageResultDTO;
use Maatify\EventLogging\DeliveryOperations\DTO\DeliveryOperationsSummaryDTO;
use Maatify\EventLogging\DeliveryOperations\Repository\DeliveryOperationsAdminQueryInterface;
use Maatify\EventLogging\DeliveryOperations\Repository\DeliveryOperationsQueryInterface;
use Maatify\EventLogging\DeliveryOperations\Repository\DeliveryOperationsReportInterface;

/**
 * Reads and counts stored delivery operation events.
 *
 * Use `paginate()` for screens, and `find()` or `read()` for large amounts of events. `summarize()` and `trend()`
 * count events for reports.
 */
final readonly class DeliveryOperationsReader implements DeliveryOperationsAdminQueryInterface, DeliveryOperationsQueryInterface, DeliveryOperationsReportInterface
{
    public function __construct(
        private DeliveryOperationsAdminQueryInterface $pages,
        private DeliveryOperationsQueryInterface $cursorReads,
        private DeliveryOperationsReportInterface $reports,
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

    public function summarize(DeliveryOperationsAdminQueryRequestDTO $request, int $top = 10): DeliveryOperationsSummaryDTO
    {
        return $this->reports->summarize($request, $top);
    }

    public function trend(DeliveryOperationsAdminQueryRequestDTO $request, TrendIntervalEnum $interval, DateTimeZone $timeZone): array
    {
        return $this->reports->trend($request, $interval, $timeZone);
    }
}
