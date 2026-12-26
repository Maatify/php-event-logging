<?php

declare(strict_types=1);

namespace Maatify\EventLogging\BehaviorTrace\Repository;

use DateTimeImmutable;
use Maatify\EventLogging\BehaviorTrace\Exception\BehaviorTraceStorageException;
use Maatify\EventLogging\Common\DTO\RetentionRunResultDTO;

/**
 * Moves and deletes old behavior trace events. Each method takes the oldest events first, and only those before the date.
 *
 * @internal
 */
interface BehaviorTraceArchiveInterface
{
    /** @throws BehaviorTraceStorageException */
    public function move(DateTimeImmutable $before, int $limit): RetentionRunResultDTO;

    /** @throws BehaviorTraceStorageException */
    public function delete(DateTimeImmutable $before, int $limit): RetentionRunResultDTO;

    /** @throws BehaviorTraceStorageException */
    public function deleteArchived(DateTimeImmutable $before, int $limit): RetentionRunResultDTO;
}
