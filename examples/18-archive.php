<?php

declare(strict_types=1);

require_once __DIR__ . '/00-bootstrap.php';

use Maatify\EventLogging\AuditTrail\Criteria\AuditTrailAdminQueryRequestDTO;
use Maatify\EventLogging\AuditTrail\Factory\AuditTrailFactory;

/**
 * 18 - Archive
 *
 * Move old audit trail events to the archive table, and read both tables together. A host runs the first part regularly,
 * such as once a day from cron. It needs schema/schema.maa_event_logging_audit_trail_archive.sql.
 */

$pdo = example_pdo();
$archiver = AuditTrailFactory::createArchiver($pdo, example_clock());

// Your own policy decides about the number of days.
$result = $archiver->archive(olderThanDays: 90);
echo "Moved {$result->events} events to the archive.\n";
if ($result->hasMore) {
    echo "The next run continues.\n";
}

// This deletes events permanently. The age is that of the event, not the time since it was archived.
$deleted = $archiver->deleteArchived(olderThanDays: 730);
echo "Deleted {$deleted->events} archived events.\n";

$page = AuditTrailFactory::createReader($pdo, includeArchive: true)->paginate(new AuditTrailAdminQueryRequestDTO());
echo "Found {$page->total} events in both tables.\n";
