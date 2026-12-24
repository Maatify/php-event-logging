<?php

declare(strict_types=1);

require_once __DIR__ . '/00-bootstrap.php';

use Maatify\EventLogging\Factory\EventLoggingProviderFactory;
use Maatify\EventLogging\AuditTrail\Command\RecordAuditTrailCommand;

/**
 * 04 - Audit Trail Record
 *
 * Show how to record an audit trail event.
 * Demonstrates both the primitive record() method and recordCommand().
 */

$logger = example_logger();
$provider = EventLoggingProviderFactory::createDefault(example_pdo(), example_clock(), $logger);
$auditTrail = $provider->auditTrail();

echo "Recording via primitive method...\n";
// Using the primitive convenience method
$auditTrail->record(
    eventKey: 'user_login',
    actorType: 'user',
    actorId: 42,
    entityType: 'session',
    entityId: 123,
);

echo "Recording via command method...\n";
// Using a Command object
$command = new RecordAuditTrailCommand(
    eventKey: 'user_logout',
    actorType: 'user',
    actorId: 42,
    entityType: 'session',
    entityId: 123,
    metadata: ['reason' => 'user_initiated'],
);
$auditTrail->recordCommand($command);

example_require_no_reports($logger);
echo "Recorded audit trail events.\n";
