<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuthoritativeAudit\Service;

use DateTimeZone;
use Maatify\EventLogging\AuthoritativeAudit\Criteria\AuthoritativeAuditAdminQueryRequestDTO;
use Maatify\EventLogging\AuthoritativeAudit\Criteria\AuthoritativeAuditCursorDTO;
use Maatify\EventLogging\AuthoritativeAudit\Criteria\AuthoritativeAuditQueryDTO;
use Maatify\EventLogging\AuthoritativeAudit\DTO\AuthoritativeAuditAdminPageResultDTO;
use Maatify\EventLogging\AuthoritativeAudit\DTO\AuthoritativeAuditSummaryDTO;
use Maatify\EventLogging\AuthoritativeAudit\Repository\AuthoritativeAuditAdminQueryInterface;
use Maatify\EventLogging\AuthoritativeAudit\Repository\AuthoritativeAuditQueryInterface;
use Maatify\EventLogging\AuthoritativeAudit\Repository\AuthoritativeAuditReportInterface;
use Maatify\EventLogging\Common\Enum\TrendIntervalEnum;

/**
 * Reads and counts stored authoritative audit events.
 *
 * Use `paginate()` for screens, and `find()` or `read()` for large amounts of events. `summarize()` and `trend()`
 * count events for reports.
 *
 * It reads the log table. The recorder does not write to it. {@see AuthoritativeAuditOutboxWorker} copies events there.
 */
final readonly class AuthoritativeAuditReader implements AuthoritativeAuditAdminQueryInterface, AuthoritativeAuditQueryInterface, AuthoritativeAuditReportInterface
{
    public function __construct(
        private AuthoritativeAuditAdminQueryInterface $pages,
        private AuthoritativeAuditQueryInterface $cursorReads,
        private AuthoritativeAuditReportInterface $reports,
    ) {}

    public function paginate(AuthoritativeAuditAdminQueryRequestDTO $request): AuthoritativeAuditAdminPageResultDTO
    {
        return $this->pages->paginate($request);
    }

    public function find(AuthoritativeAuditQueryDTO $query): array
    {
        return $this->cursorReads->find($query);
    }

    public function read(?AuthoritativeAuditCursorDTO $cursor = null, int $limit = 100): iterable
    {
        return $this->cursorReads->read($cursor, $limit);
    }

    public function summarize(AuthoritativeAuditAdminQueryRequestDTO $request, int $top = 10): AuthoritativeAuditSummaryDTO
    {
        return $this->reports->summarize($request, $top);
    }

    public function trend(AuthoritativeAuditAdminQueryRequestDTO $request, TrendIntervalEnum $interval, DateTimeZone $timeZone): array
    {
        return $this->reports->trend($request, $interval, $timeZone);
    }
}
