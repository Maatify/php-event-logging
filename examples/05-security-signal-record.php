<?php

declare(strict_types=1);

require_once __DIR__ . '/00-bootstrap.php';

use Maatify\EventLogging\Factory\EventLoggingProviderFactory;
use Maatify\EventLogging\SecuritySignals\Command\RecordSecuritySignalCommand;

/**
 * 05 - Security Signal Record
 *
 * Show how to record a security signal.
 * The Recorder applies structural metadata sanitization before the writer boundary.
 * Do not place arbitrary secrets in metadata; free-text secret detection is not provided.
 */

$logger = example_logger();
$provider = EventLoggingProviderFactory::createDefault(example_pdo(), example_clock(), $logger);
$securitySignals = $provider->securitySignals();

$command = new RecordSecuritySignalCommand(
    signalType: 'failed_login',
    severity: 'WARNING',
    actorType: 'user',
    actorId: 42,
    metadata: ['ip_blacklisted' => true],
);

$securitySignals->recordCommand($command);

example_require_no_reports($logger);
echo "Recorded security signal event.\n";
