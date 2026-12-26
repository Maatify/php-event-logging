<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuthoritativeAudit\Repository;

use DateTimeZone;
use Maatify\EventLogging\AuthoritativeAudit\Criteria\AuthoritativeAuditAdminQueryRequestDTO;
use Maatify\EventLogging\AuthoritativeAudit\DTO\AuthoritativeAuditSummaryDTO;
use Maatify\EventLogging\AuthoritativeAudit\Exception\AuthoritativeAuditAdminQueryInvalidArgumentException;
use Maatify\EventLogging\AuthoritativeAudit\Exception\AuthoritativeAuditStorageException;
use Maatify\EventLogging\Common\DTO\TrendPointDTO;
use Maatify\EventLogging\Common\Enum\TrendIntervalEnum;

/**
 * Counts authoritative audit events.
 *
 * A report uses the filters of the request, whose `after` and `before` are required here. It ignores the page and the
 * sort order.
 *
 * It reads the log table, so it counts an event only after the outbox worker has copied it there.
 */
interface AuthoritativeAuditReportInterface
{
    /**
     * Counts the matching events and finds their most frequent values. Equal counts are ordered by value, null
     * first.
     *
     * The numbers come from separate reads, so concurrent writes can make them disagree. When they must agree, the
     * host must call this in a transaction whose isolation level gives all reads one snapshot, such as `REPEATABLE
     * READ` in MySQL.
     *
     * @param int $top Longest length of each list, from 1 to 100.
     *
     * @throws AuthoritativeAuditAdminQueryInvalidArgumentException When `after` or `before` is missing or `$top` is not valid.
     * @throws AuthoritativeAuditStorageException When the database fails or returns an invalid row.
     */
    public function summarize(AuthoritativeAuditAdminQueryRequestDTO $request, int $top = 10): AuthoritativeAuditSummaryDTO;

    /**
     * Counts the matching events of each period from the one that contains `after` to the one that contains `before`.
     *
     * A period without events is returned with 0.
     *
     * @return non-empty-list<TrendPointDTO> Oldest period first.
     *
     * @throws AuthoritativeAuditAdminQueryInvalidArgumentException When `after` or `before` is missing, or the range has more
     *     than 1000 periods.
     * @throws AuthoritativeAuditStorageException When the database fails or returns an invalid row.
     */
    public function trend(AuthoritativeAuditAdminQueryRequestDTO $request, TrendIntervalEnum $interval, DateTimeZone $timeZone): array;
}
