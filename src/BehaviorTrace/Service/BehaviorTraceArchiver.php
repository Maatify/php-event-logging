<?php

declare(strict_types=1);

namespace Maatify\EventLogging\BehaviorTrace\Service;

use DateTimeImmutable;
use DateTimeZone;
use Maatify\EventLogging\BehaviorTrace\Exception\BehaviorTraceInvalidArgumentException;
use Maatify\EventLogging\BehaviorTrace\Exception\BehaviorTraceStorageException;
use Maatify\EventLogging\BehaviorTrace\Factory\BehaviorTraceFactory;
use Maatify\EventLogging\BehaviorTrace\Repository\BehaviorTraceArchiveInterface;
use Maatify\EventLogging\Common\DTO\RetentionRunResultDTO;
use Maatify\SharedCommon\Contracts\ClockInterface;

/**
 * Moves old behavior trace events to the archive table, and deletes events that are no longer needed.
 *
 * Nothing happens until the host calls a method, such as once a day from cron. Each method handles the oldest events
 * first, in batches of up to 1000 that each have their own transaction. When a run fails, the batches before the failure
 * stay done and the next run continues. Create an archiver with {@see BehaviorTraceFactory::createArchiver()}.
 *
 * A day has 24 hours here. `$olderThanDays` must be from 1 to 36500. A limit below 1 is raised to 1.
 */
final readonly class BehaviorTraceArchiver
{
    private const int MAX_DAYS = 36500;

    /** @internal Use the factory, because the storage is not part of the public contract. */
    public function __construct(
        private BehaviorTraceArchiveInterface $archive,
        private ClockInterface $clock,
    ) {}

    /**
     * Moves up to $limit events to the archive table, unchanged and with their IDs.
     *
     * @throws BehaviorTraceInvalidArgumentException When $olderThanDays is out of range.
     * @throws BehaviorTraceStorageException When the database fails, the archive table is missing or has other columns, or
     *     the connection has an open transaction or no autocommit.
     */
    public function archive(int $olderThanDays, int $limit = 10000): RetentionRunResultDTO
    {
        return $this->archive->move($this->before($olderThanDays), $limit);
    }

    /**
     * Permanently deletes up to $limit events from the archive table. The age is that of the event, not the time since
     * it was archived.
     *
     * @throws BehaviorTraceInvalidArgumentException When $olderThanDays is out of range.
     * @throws BehaviorTraceStorageException When the database fails, or the connection has an open transaction or no
     *     autocommit.
     */
    public function deleteArchived(int $olderThanDays, int $limit = 10000): RetentionRunResultDTO
    {
        return $this->archive->deleteArchived($this->before($olderThanDays), $limit);
    }

    /**
     * Permanently deletes up to $limit events that are not archived. The archive table is not needed or used.
     *
     * @throws BehaviorTraceInvalidArgumentException When $olderThanDays is out of range.
     * @throws BehaviorTraceStorageException When the database fails, or the connection has an open transaction or no
     *     autocommit.
     */
    public function deleteWithoutArchiving(int $olderThanDays, int $limit = 10000): RetentionRunResultDTO
    {
        return $this->archive->delete($this->before($olderThanDays), $limit);
    }

    /** @throws BehaviorTraceInvalidArgumentException */
    private function before(int $olderThanDays): DateTimeImmutable
    {
        if ($olderThanDays < 1 || $olderThanDays > self::MAX_DAYS) {
            throw BehaviorTraceInvalidArgumentException::invalidAge(self::MAX_DAYS);
        }

        return $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->modify("-$olderThanDays days");
    }
}
