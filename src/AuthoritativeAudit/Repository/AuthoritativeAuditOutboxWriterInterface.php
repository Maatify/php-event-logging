<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuthoritativeAudit\Repository;

use Maatify\EventLogging\AuthoritativeAudit\DTO\AuthoritativeAuditOutboxWriteDTO;
use Maatify\EventLogging\AuthoritativeAudit\Exception\AuthoritativeAuditStorageException;

/**
 * Stores authoritative audit events in the outbox.
 *
 * An implementation must write inside the caller's transaction and must throw when it cannot store the event.
 */
interface AuthoritativeAuditOutboxWriterInterface
{
    /** @throws AuthoritativeAuditStorageException When the event cannot be stored. */
    public function write(AuthoritativeAuditOutboxWriteDTO $dto): void;
}
