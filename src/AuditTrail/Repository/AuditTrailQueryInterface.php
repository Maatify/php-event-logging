<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuditTrail\Repository;

use Maatify\EventLogging\AuditTrail\Criteria\AuditTrailCursorDTO;
use Maatify\EventLogging\AuditTrail\Criteria\AuditTrailQueryDTO;
use Maatify\EventLogging\AuditTrail\DTO\AuditTrailViewDTO;
use Maatify\EventLogging\AuditTrail\Exception\AuditTrailStorageException;

/** Reads audit trail events by cursor. */
interface AuditTrailQueryInterface
{
    /**
     * Returns the matching events, newest first, up to the limit of the query.
     *
     * @return array<AuditTrailViewDTO>
     * @throws AuditTrailStorageException When the database fails or a stored row is invalid.
     */
    public function find(AuditTrailQueryDTO $query): array;

    /**
     * Reads events oldest first, starting after the cursor. Null starts at the oldest event.
     *
     * The query runs while the result is iterated, so a failure also appears there. The result can
     * be iterated only once.
     *
     * An event can be stored after later ones were read. A saved cursor that has passed its position never returns it.
     *
     * @return iterable<AuditTrailViewDTO>
     * @throws AuditTrailStorageException When the database fails or a stored row is invalid.
     */
    public function read(?AuditTrailCursorDTO $cursor, int $limit = 100): iterable;
}
