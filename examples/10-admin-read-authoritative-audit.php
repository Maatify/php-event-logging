<?php

declare(strict_types=1);

require_once __DIR__ . '/00-bootstrap.php';

use Maatify\EventLogging\AuthoritativeAudit\Criteria\AuthoritativeAuditAdminQueryRequestDTO;
use Maatify\EventLogging\AuthoritativeAudit\Factory\AuthoritativeAuditFactory;

/**
 * 10 - Read a Page of the AuthoritativeAudit Log
 *
 * Show one page of authoritative audit events. The reader reads the log table and never the outbox, so it finds
 * an event only after the outbox worker of example 16 has copied it.
 */

// A host that reads one domain can build only its reader.
$auditLog = AuthoritativeAuditFactory::createReader(example_pdo());
$request = new AuthoritativeAuditAdminQueryRequestDTO(
    actorType: 'admin',
    actorId: 1,
    action: 'role.assign',
    page: 1,
    perPage: 20,
    sortBy: 'occurred_at',
    sortDirection: 'DESC',
);

echo "Attempting to query authoritative audit...\n";
$page = $auditLog->paginate($request);
echo sprintf(
    "Found %d page items (page %d/%d, per-page %d; %d filtered of %d total; next page: %s).\n",
    count($page->items),
    $page->page,
    $page->totalPages,
    $page->perPage,
    $page->filtered,
    $page->total,
    $page->hasNext ? 'yes' : 'no',
);
foreach ($page->items as $result) {
    echo "- Action: " . $result->action . " at " . $result->occurredAt->format(\DateTimeInterface::ATOM) . "\n";
}
