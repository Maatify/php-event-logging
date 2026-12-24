<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuthoritativeAudit\Repository;

use Maatify\EventLogging\AuthoritativeAudit\Criteria\AuthoritativeAuditQueryDTO;
use Maatify\EventLogging\AuthoritativeAudit\DTO\AuthoritativeAuditViewDTO;
use Maatify\EventLogging\AuthoritativeAudit\Exception\AuthoritativeAuditStorageException;

/**
 * Reads authoritative audit events by cursor.
 *
 * It reads the log table. This package writes only to the outbox and does not copy events from there to the log.
 */
interface AuthoritativeAuditQueryInterface
{
    /**
     * Returns the matching events, newest first, up to the limit of the query.
     *
     * @return array<AuthoritativeAuditViewDTO>
     * @throws AuthoritativeAuditStorageException When the database fails or a stored row is invalid.
     */
    public function find(AuthoritativeAuditQueryDTO $query): array;
}
