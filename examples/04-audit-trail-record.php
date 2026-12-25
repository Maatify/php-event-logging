<?php

declare(strict_types=1);

require_once __DIR__ . '/00-bootstrap.php';

use Maatify\EventLogging\Factory\EventLoggingProviderFactory;
use Maatify\EventLogging\AuditTrail\Command\RecordAuditTrailCommand;
use Maatify\EventLogging\Common\UrlSanitizer;

/**
 * 04 - Audit Trail Record
 *
 * Show how to record an audit trail event.
 * Demonstrates both the primitive record() method and recordCommand(), and removes secrets from a URL in the metadata.
 */

$logger = example_logger();
$provider = EventLoggingProviderFactory::createDefault(example_pdo(), example_clock(), $logger);
$auditTrail = $provider->auditTrail();

echo "Recording via primitive method...\n";
// Using the primitive convenience method
$auditTrail->record(
    eventKey: 'customer.view',
    actorType: 'user',
    actorId: 42,
    entityType: 'customer',
    entityId: 123,
);

echo "Recording via command method...\n";
// Using a Command object
$command = new RecordAuditTrailCommand(
    eventKey: 'customer.export',
    actorType: 'user',
    actorId: 42,
    entityType: 'customer',
    entityId: 123,
    metadata: ['format' => 'csv', 'source' => UrlSanitizer::sanitizePath('https://example.com/reports/token/abc?email=a@example.com')],
);
$auditTrail->recordCommand($command);

example_require_no_reports($logger);
echo "Recorded audit trail events.\n";
