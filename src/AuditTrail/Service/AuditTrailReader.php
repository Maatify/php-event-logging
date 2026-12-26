<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuditTrail\Service;

use Maatify\EventLogging\AuditTrail\Criteria\AuditTrailAdminQueryRequestDTO;
use Maatify\EventLogging\AuditTrail\Criteria\AuditTrailCursorDTO;
use Maatify\EventLogging\AuditTrail\Criteria\AuditTrailQueryDTO;
use Maatify\EventLogging\AuditTrail\DTO\AuditTrailAdminPageResultDTO;
use Maatify\EventLogging\AuditTrail\Repository\AuditTrailAdminQueryInterface;
use Maatify\EventLogging\AuditTrail\Repository\AuditTrailQueryInterface;

/**
 * Reads stored audit trail events.
 *
 * Use `paginate()` for screens, and `find()` or `read()` for large amounts of events.
 */
final readonly class AuditTrailReader implements AuditTrailAdminQueryInterface, AuditTrailQueryInterface
{
    public function __construct(
        private AuditTrailAdminQueryInterface $pages,
        private AuditTrailQueryInterface $cursorReads,
    ) {}

    public function paginate(AuditTrailAdminQueryRequestDTO $request): AuditTrailAdminPageResultDTO
    {
        return $this->pages->paginate($request);
    }

    public function find(AuditTrailQueryDTO $query): array
    {
        return $this->cursorReads->find($query);
    }

    public function read(?AuditTrailCursorDTO $cursor = null, int $limit = 100): iterable
    {
        return $this->cursorReads->read($cursor, $limit);
    }
}
