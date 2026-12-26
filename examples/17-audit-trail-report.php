<?php

declare(strict_types=1);

require_once __DIR__ . '/00-bootstrap.php';

use Maatify\EventLogging\AuditTrail\Criteria\AuditTrailAdminQueryRequestDTO;
use Maatify\EventLogging\Common\Enum\TrendIntervalEnum;
use Maatify\EventLogging\Factory\EventLoggingProviderFactory;

/**
 * 17 - Audit Trail Report
 *
 * Count the events of the last seven days for a dashboard: totals, the most frequent values, and a number for each day.
 */

$auditTrail = EventLoggingProviderFactory::createReader(example_pdo())->auditTrail();

// A report needs both dates. It accepts the same filters as a page of events, such as entityType.
$zone = new DateTimeZone('Africa/Cairo');
$request = new AuditTrailAdminQueryRequestDTO(
    after: new DateTimeImmutable('today -6 days', $zone),
    before: new DateTimeImmutable('now', $zone),
);

$summary = $auditTrail->summarize($request, top: 5);
echo "Counted {$summary->events} events of {$summary->actors} actors.\n";
foreach ($summary->topEventKeys as $count) {
    echo "- {$count->value}: {$count->events}\n";
}

// Every day of the range is present, also a day without events.
$days = $auditTrail->trend($request, TrendIntervalEnum::DAY, $zone);
echo 'Days: ' . count($days) . "\n";
foreach ($days as $day) {
    echo "- {$day->start->format('Y-m-d')}: {$day->events}\n";
}
