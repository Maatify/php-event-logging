<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuthoritativeAudit\Repository;

use Maatify\EventLogging\AuthoritativeAudit\Criteria\AuthoritativeAuditCursorDTO;
use Maatify\EventLogging\AuthoritativeAudit\Criteria\AuthoritativeAuditQueryDTO;
use Maatify\EventLogging\AuthoritativeAudit\DTO\AuthoritativeAuditViewDTO;
use Maatify\EventLogging\AuthoritativeAudit\Exception\AuthoritativeAuditStorageException;

/**
 * Reads authoritative audit events by cursor.
 *
 * It reads the log table. The recorder writes only to the outbox, and the outbox worker copies events from there.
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

    /**
     * Reads events oldest first, starting after the cursor. Null starts at the oldest event.
     *
     * The query runs while the result is iterated, so a failure also appears there. The result can
     * be iterated only once.
     *
     * An event can be stored after later ones were read. A saved cursor that has passed its position never returns it.
     *
     * @return iterable<AuthoritativeAuditViewDTO>
     * @throws AuthoritativeAuditStorageException When the database fails or a stored row is invalid.
     */
    public function read(?AuthoritativeAuditCursorDTO $cursor, int $limit = 100): iterable;
}
