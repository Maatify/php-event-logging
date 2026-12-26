<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuditTrail\Repository;

use DateTimeZone;
use Maatify\EventLogging\AuditTrail\Criteria\AuditTrailAdminQueryRequestDTO;
use Maatify\EventLogging\AuditTrail\DTO\AuditTrailSummaryDTO;
use Maatify\EventLogging\AuditTrail\Exception\AuditTrailAdminQueryInvalidArgumentException;
use Maatify\EventLogging\AuditTrail\Exception\AuditTrailStorageException;
use Maatify\EventLogging\Common\DTO\TrendPointDTO;
use Maatify\EventLogging\Common\Enum\TrendIntervalEnum;

/**
 * Counts audit trail events.
 *
 * A report uses the filters of the request, whose `after` and `before` are required here. It ignores the page and the
 * sort order.
 */
interface AuditTrailReportInterface
{
    /**
     * Counts the matching events and finds their most frequent values. Equal counts are ordered by value.
     *
     * The numbers come from separate reads, so concurrent writes can make them disagree. When they must agree, the
     * host must call this in a transaction whose isolation level gives all reads one snapshot, such as `REPEATABLE
     * READ` in MySQL.
     *
     * @param int $top Longest length of each list, from 1 to 100.
     *
     * @throws AuditTrailAdminQueryInvalidArgumentException When `after` or `before` is missing or `$top` is not valid.
     * @throws AuditTrailStorageException When the database fails or returns an invalid row.
     */
    public function summarize(AuditTrailAdminQueryRequestDTO $request, int $top = 10): AuditTrailSummaryDTO;

    /**
     * Counts the matching events of each period from the one that contains `after` to the one that contains `before`.
     *
     * A period without events is returned with 0.
     *
     * @return non-empty-list<TrendPointDTO> Oldest period first.
     *
     * @throws AuditTrailAdminQueryInvalidArgumentException When `after` or `before` is missing, or the range has more
     *     than 1000 periods.
     * @throws AuditTrailStorageException When the database fails or returns an invalid row.
     */
    public function trend(AuditTrailAdminQueryRequestDTO $request, TrendIntervalEnum $interval, DateTimeZone $timeZone): array;
}
