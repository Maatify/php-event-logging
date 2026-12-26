<?php

declare(strict_types=1);

namespace Maatify\EventLogging\SecuritySignals\Service;

use DateTimeZone;
use Maatify\EventLogging\Common\Enum\TrendIntervalEnum;
use Maatify\EventLogging\SecuritySignals\Criteria\SecuritySignalsAdminQueryRequestDTO;
use Maatify\EventLogging\SecuritySignals\Criteria\SecuritySignalsCursorDTO;
use Maatify\EventLogging\SecuritySignals\Criteria\SecuritySignalsQueryDTO;
use Maatify\EventLogging\SecuritySignals\DTO\SecuritySignalsAdminPageResultDTO;
use Maatify\EventLogging\SecuritySignals\DTO\SecuritySignalsSummaryDTO;
use Maatify\EventLogging\SecuritySignals\Repository\SecuritySignalsAdminQueryInterface;
use Maatify\EventLogging\SecuritySignals\Repository\SecuritySignalsQueryInterface;
use Maatify\EventLogging\SecuritySignals\Repository\SecuritySignalsReportInterface;

/**
 * Reads and counts stored security signal events.
 *
 * Use `paginate()` for screens, and `find()` or `read()` for large amounts of events. `summarize()` and `trend()`
 * count events for reports.
 */
final readonly class SecuritySignalsReader implements SecuritySignalsAdminQueryInterface, SecuritySignalsQueryInterface, SecuritySignalsReportInterface
{
    public function __construct(
        private SecuritySignalsAdminQueryInterface $pages,
        private SecuritySignalsQueryInterface $cursorReads,
        private SecuritySignalsReportInterface $reports,
    ) {}

    public function paginate(SecuritySignalsAdminQueryRequestDTO $request): SecuritySignalsAdminPageResultDTO
    {
        return $this->pages->paginate($request);
    }

    public function find(SecuritySignalsQueryDTO $query): array
    {
        return $this->cursorReads->find($query);
    }

    public function read(?SecuritySignalsCursorDTO $cursor = null, int $limit = 100): iterable
    {
        return $this->cursorReads->read($cursor, $limit);
    }

    public function summarize(SecuritySignalsAdminQueryRequestDTO $request, int $top = 10): SecuritySignalsSummaryDTO
    {
        return $this->reports->summarize($request, $top);
    }

    public function trend(SecuritySignalsAdminQueryRequestDTO $request, TrendIntervalEnum $interval, DateTimeZone $timeZone): array
    {
        return $this->reports->trend($request, $interval, $timeZone);
    }
}
