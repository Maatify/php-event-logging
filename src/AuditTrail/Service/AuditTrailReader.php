<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuditTrail\Service;

use DateTimeZone;
use Maatify\EventLogging\AuditTrail\Criteria\AuditTrailAdminQueryRequestDTO;
use Maatify\EventLogging\AuditTrail\Criteria\AuditTrailCursorDTO;
use Maatify\EventLogging\AuditTrail\Criteria\AuditTrailQueryDTO;
use Maatify\EventLogging\AuditTrail\DTO\AuditTrailAdminPageResultDTO;
use Maatify\EventLogging\AuditTrail\DTO\AuditTrailSummaryDTO;
use Maatify\EventLogging\AuditTrail\Repository\AuditTrailAdminQueryInterface;
use Maatify\EventLogging\AuditTrail\Repository\AuditTrailQueryInterface;
use Maatify\EventLogging\AuditTrail\Repository\AuditTrailReportInterface;
use Maatify\EventLogging\Common\Enum\TrendIntervalEnum;

/**
 * Reads and counts stored audit trail events.
 *
 * Use `paginate()` for screens, and `find()` or `read()` for large amounts of events. `summarize()` and `trend()`
 * count events for reports.
 */
final readonly class AuditTrailReader implements AuditTrailAdminQueryInterface, AuditTrailQueryInterface, AuditTrailReportInterface
{
    public function __construct(
        private AuditTrailAdminQueryInterface $pages,
        private AuditTrailQueryInterface $cursorReads,
        private AuditTrailReportInterface $reports,
    ) {}

    public function paginate(AuditTrailAdminQueryRequestDTO $request): AuditTrailAdminPageResultDTO
    {
        return $this->pages->paginate($request);
    }

    public function find(AuditTrailQueryDTO $query): array
    {
        return $this->cursorReads->find($query);
    }

    public function read(?AuditTrailCursorDTO $cursor = null, int $limit = 100): iterable
    {
        return $this->cursorReads->read($cursor, $limit);
    }

    public function summarize(AuditTrailAdminQueryRequestDTO $request, int $top = 10): AuditTrailSummaryDTO
    {
        return $this->reports->summarize($request, $top);
    }

    public function trend(AuditTrailAdminQueryRequestDTO $request, TrendIntervalEnum $interval, DateTimeZone $timeZone): array
    {
        return $this->reports->trend($request, $interval, $timeZone);
    }
}
