<?php

declare(strict_types=1);

require_once __DIR__ . '/00-bootstrap.php';

use Maatify\EventLogging\AuditTrail\Criteria\AuditTrailAdminQueryRequestDTO;
use Maatify\EventLogging\Factory\EventLoggingProviderFactory;

/**
 * 09 - Read a Page of the AuditTrail
 *
 * Show one page of events with filters and totals, as an administrative screen needs it.
 * This is the normal way to read. Example 11 shows the cursor reads for large amounts of events.
 */

// The reading provider needs only a connection. It has one reader for each domain.
$events = EventLoggingProviderFactory::createReader(example_pdo());
$request = new AuditTrailAdminQueryRequestDTO(
    actorType: 'user',
    actorId: 42,
    page: 1,
    perPage: 20,
    sortBy: 'occurred_at',
    sortDirection: 'DESC',
);

// A read failure throws a domain storage exception. Reads are never fail-open.
echo "Attempting to query audit trail...\n";
$page = $events->auditTrail()->paginate($request);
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
    echo "- Event: " . $result->eventKey . " at " . $result->occurredAt->format(\DateTimeInterface::ATOM) . "\n";
}
