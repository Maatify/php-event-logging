<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuthoritativeAudit\Repository;

use Maatify\EventLogging\AuthoritativeAudit\DTO\AuthoritativeAuditAdminPageResultDTO;
use Maatify\EventLogging\AuthoritativeAudit\Criteria\AuthoritativeAuditAdminQueryRequestDTO;
use Maatify\EventLogging\AuthoritativeAudit\Exception\AuthoritativeAuditAdminQueryExecutionException;
use Maatify\EventLogging\AuthoritativeAudit\Exception\AuthoritativeAuditAdminQueryInvalidArgumentException;
use Maatify\EventLogging\AuthoritativeAudit\Exception\AuthoritativeAuditStorageException;

/**
 * Reads authoritative audit events by page number, with totals. {@see AuthoritativeAuditQueryInterface} reads them by
 * cursor.
 *
 * It reads the log table. This package writes only to the outbox and does not copy events from there to the log.
 */
interface AuthoritativeAuditAdminQueryInterface
{
    /**
     * Returns one page. Without matches it is an empty first page, and a page after the last one returns the first.
     *
     * Counts and events are separate reads, so concurrent writes can make them disagree. When they must agree, the
     * host must call this in a transaction whose isolation level gives all reads one snapshot, such as `REPEATABLE
     * READ` in MySQL. An open transaction alone does not guarantee that.
     *
     * @throws AuthoritativeAuditStorageException When the database fails or a stored row is invalid.
     * @throws AuthoritativeAuditAdminQueryExecutionException When the pagination library rejects the query.
     */
    public function paginate(AuthoritativeAuditAdminQueryRequestDTO $request): AuthoritativeAuditAdminPageResultDTO;
}
