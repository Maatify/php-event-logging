<?php

declare(strict_types=1);

require_once __DIR__ . '/00-bootstrap.php';

use Maatify\EventLogging\AuditTrail\Criteria\AuditTrailQueryDTO;
use Maatify\EventLogging\AuditTrail\Repository\Mysql\AuditTrailQueryMysqlRepository;
use Maatify\EventLogging\BehaviorTrace\Criteria\BehaviorTraceCursorDTO;
use Maatify\EventLogging\BehaviorTrace\Repository\Mysql\BehaviorTraceQueryMysqlRepository;

/**
 * 11 - Cursor Reads
 *
 * Read events in batches, for work such as an export. Each batch continues after the last event of the one before.
 * Examples 09 and 10 show numbered pages for an administrative screen instead.
 */

$pdo = example_pdo();

// find() starts at the newest event. A batch of one keeps the example short; a real export uses hundreds.
$batchSize = 1;
$auditTrail = new AuditTrailQueryMysqlRepository($pdo);
$last = null;
$fetched = 0;
$batchNumber = 0;

do {
    $batch = $auditTrail->find(new AuditTrailQueryDTO(
        cursorOccurredAt: $last?->occurredAt,
        cursorId: $last?->id,
        limit: $batchSize,
    ));

    $batchNumber++;

    foreach ($batch as $event) {
        echo "- Batch {$batchNumber}, audit trail event: {$event->eventKey}\n";
        $last = $event;
        $fetched++;
    }
} while (count($batch) === $batchSize);

echo "Fetched {$fetched} rows, newest first.\n";

// read() starts at the oldest event. The last cursor can be saved to continue later, but an event that is stored late
// with an earlier time lies behind it. The Usage Guide explains how to handle this.
$cursor = null;
$read = 0;

foreach ((new BehaviorTraceQueryMysqlRepository($pdo))->read($cursor, limit: 100) as $event) {
    echo "- Behavior trace event: {$event->action}\n";
    $cursor = new BehaviorTraceCursorDTO($event->context->occurredAt, $event->id);
    $read++;
}

echo "Read {$read} rows, oldest first.\n";
