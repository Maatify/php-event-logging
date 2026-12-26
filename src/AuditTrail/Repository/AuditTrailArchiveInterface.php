<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuditTrail\Repository;

use DateTimeImmutable;
use Maatify\EventLogging\AuditTrail\Exception\AuditTrailStorageException;
use Maatify\EventLogging\Common\DTO\RetentionRunResultDTO;

/**
 * Moves and deletes old audit trail events. Each method takes the oldest events first, and only those before the date.
 *
 * @internal
 */
interface AuditTrailArchiveInterface
{
    /** @throws AuditTrailStorageException */
    public function move(DateTimeImmutable $before, int $limit): RetentionRunResultDTO;

    /** @throws AuditTrailStorageException */
    public function delete(DateTimeImmutable $before, int $limit): RetentionRunResultDTO;

    /** @throws AuditTrailStorageException */
    public function deleteArchived(DateTimeImmutable $before, int $limit): RetentionRunResultDTO;
}
