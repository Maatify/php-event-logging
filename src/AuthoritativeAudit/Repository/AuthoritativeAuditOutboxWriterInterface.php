<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuthoritativeAudit\Repository;

use Maatify\EventLogging\AuthoritativeAudit\DTO\AuthoritativeAuditOutboxWriteDTO;
use Maatify\EventLogging\AuthoritativeAudit\Exception\AuthoritativeAuditStorageException;

/**
 * Stores authoritative audit events in the outbox.
 *
 * An implementation must write inside the caller's transaction and must throw when it cannot store the event.
 * It must also add the event ID and time to `maa_event_logging_authoritative_audit_pending` in the same transaction.
 * Otherwise the outbox worker does not find the event.
 */
interface AuthoritativeAuditOutboxWriterInterface
{
    /** @throws AuthoritativeAuditStorageException When the event cannot be stored. */
    public function write(AuthoritativeAuditOutboxWriteDTO $dto): void;
}
