<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuditTrail\Repository;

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
}
