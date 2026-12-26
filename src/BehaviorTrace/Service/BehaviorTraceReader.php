<?php

declare(strict_types=1);

namespace Maatify\EventLogging\BehaviorTrace\Service;

use DateTimeZone;
use Maatify\EventLogging\BehaviorTrace\Criteria\BehaviorTraceAdminQueryRequestDTO;
use Maatify\EventLogging\BehaviorTrace\Criteria\BehaviorTraceCursorDTO;
use Maatify\EventLogging\BehaviorTrace\Criteria\BehaviorTraceQueryDTO;
use Maatify\EventLogging\BehaviorTrace\DTO\BehaviorTraceAdminPageResultDTO;
use Maatify\EventLogging\BehaviorTrace\DTO\BehaviorTraceSummaryDTO;
use Maatify\EventLogging\BehaviorTrace\Repository\BehaviorTraceAdminQueryInterface;
use Maatify\EventLogging\BehaviorTrace\Repository\BehaviorTraceQueryInterface;
use Maatify\EventLogging\BehaviorTrace\Repository\BehaviorTraceReportInterface;
use Maatify\EventLogging\Common\Enum\TrendIntervalEnum;

/**
 * Reads and counts stored behavior trace events.
 *
 * Use `paginate()` for screens, and `find()` or `read()` for large amounts of events. `summarize()` and `trend()`
 * count events for reports.
 */
final readonly class BehaviorTraceReader implements BehaviorTraceAdminQueryInterface, BehaviorTraceQueryInterface, BehaviorTraceReportInterface
{
    public function __construct(
        private BehaviorTraceAdminQueryInterface $pages,
        private BehaviorTraceQueryInterface $cursorReads,
        private BehaviorTraceReportInterface $reports,
    ) {}

    public function paginate(BehaviorTraceAdminQueryRequestDTO $request): BehaviorTraceAdminPageResultDTO
    {
        return $this->pages->paginate($request);
    }

    public function find(BehaviorTraceQueryDTO $query): array
    {
        return $this->cursorReads->find($query);
    }

    public function read(?BehaviorTraceCursorDTO $cursor = null, int $limit = 100): iterable
    {
        return $this->cursorReads->read($cursor, $limit);
    }

    public function summarize(BehaviorTraceAdminQueryRequestDTO $request, int $top = 10): BehaviorTraceSummaryDTO
    {
        return $this->reports->summarize($request, $top);
    }

    public function trend(BehaviorTraceAdminQueryRequestDTO $request, TrendIntervalEnum $interval, DateTimeZone $timeZone): array
    {
        return $this->reports->trend($request, $interval, $timeZone);
    }
}
