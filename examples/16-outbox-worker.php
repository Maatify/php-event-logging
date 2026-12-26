<?php

declare(strict_types=1);

require_once __DIR__ . '/00-bootstrap.php';

use Maatify\EventLogging\AuthoritativeAudit\Criteria\AuthoritativeAuditAdminQueryRequestDTO;
use Maatify\EventLogging\AuthoritativeAudit\Factory\AuthoritativeAuditFactory;

/**
 * 16 - Outbox Worker
 *
 * Copy authoritative audit events from the outbox to the log, so that they can be read. A host runs a script like this
 * regularly, such as every minute from cron. Several workers can run at the same time.
 */

$pdo = example_pdo();
$worker = AuthoritativeAuditFactory::createOutboxWorker($pdo, example_clock());

$result = $worker->run(limit: 500);
echo "Copied {$result->copied} events, {$result->failed} failed, {$result->status->pending} still wait.\n";

// Alert the operators when events are set aside or wait too long. A separate check should call $worker->status(), because
// a worker that does not run cannot report anything.
if ($result->status->setAside > 0 || ($result->status->oldestPendingSeconds ?? 0) > 300) {
    fwrite(STDERR, "Authoritative audit events are not being copied.\n");
    exit(1);
}

$page = AuthoritativeAuditFactory::createReader($pdo)->paginate(new AuthoritativeAuditAdminQueryRequestDTO());
foreach ($page->items as $event) {
    echo "- {$event->action} ({$event->riskLevel})\n";
}
