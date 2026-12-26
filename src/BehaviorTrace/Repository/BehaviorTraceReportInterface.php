<?php

declare(strict_types=1);

namespace Maatify\EventLogging\BehaviorTrace\Repository;

use DateTimeZone;
use Maatify\EventLogging\BehaviorTrace\Criteria\BehaviorTraceAdminQueryRequestDTO;
use Maatify\EventLogging\BehaviorTrace\DTO\BehaviorTraceSummaryDTO;
use Maatify\EventLogging\BehaviorTrace\Exception\BehaviorTraceAdminQueryInvalidArgumentException;
use Maatify\EventLogging\BehaviorTrace\Exception\BehaviorTraceStorageException;
use Maatify\EventLogging\Common\DTO\TrendPointDTO;
use Maatify\EventLogging\Common\Enum\TrendIntervalEnum;

/**
 * Counts behavior trace events.
 *
 * A report uses the filters of the request, whose `after` and `before` are required here. It ignores the page and the
 * sort order.
 */
interface BehaviorTraceReportInterface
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
     * @throws BehaviorTraceAdminQueryInvalidArgumentException When `after` or `before` is missing or `$top` is not valid.
     * @throws BehaviorTraceStorageException When the database fails or returns an invalid row.
     */
    public function summarize(BehaviorTraceAdminQueryRequestDTO $request, int $top = 10): BehaviorTraceSummaryDTO;

    /**
     * Counts the matching events of each period from the one that contains `after` to the one that contains `before`.
     *
     * A period without events is returned with 0.
     *
     * @return non-empty-list<TrendPointDTO> Oldest period first.
     *
     * @throws BehaviorTraceAdminQueryInvalidArgumentException When `after` or `before` is missing, or the range has more
     *     than 1000 periods.
     * @throws BehaviorTraceStorageException When the database fails or returns an invalid row.
     */
    public function trend(BehaviorTraceAdminQueryRequestDTO $request, TrendIntervalEnum $interval, DateTimeZone $timeZone): array;
}
