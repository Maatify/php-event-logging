<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuthoritativeAudit\Service;

use Maatify\EventLogging\AuthoritativeAudit\Criteria\AuthoritativeAuditAdminQueryRequestDTO;
use Maatify\EventLogging\AuthoritativeAudit\Criteria\AuthoritativeAuditCursorDTO;
use Maatify\EventLogging\AuthoritativeAudit\Criteria\AuthoritativeAuditQueryDTO;
use Maatify\EventLogging\AuthoritativeAudit\DTO\AuthoritativeAuditAdminPageResultDTO;
use Maatify\EventLogging\AuthoritativeAudit\Repository\AuthoritativeAuditAdminQueryInterface;
use Maatify\EventLogging\AuthoritativeAudit\Repository\AuthoritativeAuditQueryInterface;

/**
 * Reads stored authoritative audit events.
 *
 * Use `paginate()` for screens, and `find()` or `read()` for large amounts of events.
 *
 * It reads the log table. The recorder writes only to the outbox, and {@see AuthoritativeAuditOutboxWorker} copies events from there.
 */
final readonly class AuthoritativeAuditReader implements AuthoritativeAuditAdminQueryInterface, AuthoritativeAuditQueryInterface
{
    public function __construct(
        private AuthoritativeAuditAdminQueryInterface $pages,
        private AuthoritativeAuditQueryInterface $cursorReads,
    ) {}

    public function paginate(AuthoritativeAuditAdminQueryRequestDTO $request): AuthoritativeAuditAdminPageResultDTO
    {
        return $this->pages->paginate($request);
    }

    public function find(AuthoritativeAuditQueryDTO $query): array
    {
        return $this->cursorReads->find($query);
    }

    public function read(?AuthoritativeAuditCursorDTO $cursor = null, int $limit = 100): iterable
    {
        return $this->cursorReads->read($cursor, $limit);
    }
}
