<?php

declare(strict_types=1);

require_once __DIR__ . '/00-bootstrap.php';

use Maatify\EventLogging\Factory\EventLoggingProviderFactory;

/**
 * 01 - Factory Provider Usage
 *
 * Demonstrates using EventLoggingProviderFactory to create the provider.
 * This sets up all domain recorders with the given dependencies.
 */

$provider = EventLoggingProviderFactory::createDefault(example_pdo(), example_clock(), example_logger());

// Access a domain recorder
$auditTrailRecorder = $provider->auditTrail();

// Output that it was successfully set up
echo "EventLoggingProvider set up successfully. Got instance of " . get_class($auditTrailRecorder) . "\n";
