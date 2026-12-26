<?php

declare(strict_types=1);

namespace Maatify\EventLogging\SecuritySignals\Repository;

use DateTimeZone;
use Maatify\EventLogging\SecuritySignals\Criteria\SecuritySignalsAdminQueryRequestDTO;
use Maatify\EventLogging\SecuritySignals\DTO\SecuritySignalsSummaryDTO;
use Maatify\EventLogging\SecuritySignals\Exception\SecuritySignalsAdminQueryInvalidArgumentException;
use Maatify\EventLogging\SecuritySignals\Exception\SecuritySignalsStorageException;
use Maatify\EventLogging\Common\DTO\TrendPointDTO;
use Maatify\EventLogging\Common\Enum\TrendIntervalEnum;

/**
 * Counts security signal events.
 *
 * A report uses the filters of the request, whose `after` and `before` are required here. It ignores the page and the
 * sort order.
 */
interface SecuritySignalsReportInterface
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
     * @throws SecuritySignalsAdminQueryInvalidArgumentException When `after` or `before` is missing or `$top` is not valid.
     * @throws SecuritySignalsStorageException When the database fails or returns an invalid row.
     */
    public function summarize(SecuritySignalsAdminQueryRequestDTO $request, int $top = 10): SecuritySignalsSummaryDTO;

    /**
     * Counts the matching events of each period from the one that contains `after` to the one that contains `before`.
     *
     * A period without events is returned with 0.
     *
     * @return non-empty-list<TrendPointDTO> Oldest period first.
     *
     * @throws SecuritySignalsAdminQueryInvalidArgumentException When `after` or `before` is missing, or the range has more
     *     than 1000 periods.
     * @throws SecuritySignalsStorageException When the database fails or returns an invalid row.
     */
    public function trend(SecuritySignalsAdminQueryRequestDTO $request, TrendIntervalEnum $interval, DateTimeZone $timeZone): array;
}
