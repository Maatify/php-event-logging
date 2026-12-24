<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuditTrail\Repository;

use Maatify\EventLogging\AuditTrail\DTO\AuditTrailRecordDTO;
use Maatify\EventLogging\AuditTrail\Exception\AuditTrailStorageException;

/** Stores audit trail events. Implement it to use another storage. */
interface AuditTrailLoggerInterface
{
    /**
     * Stores one event. The recorder catches any failure and reports it.
     *
     * @throws AuditTrailStorageException When the event cannot be stored.
     */
    public function write(AuditTrailRecordDTO $record): void;
}
