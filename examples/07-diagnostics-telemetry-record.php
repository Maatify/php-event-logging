<?php

declare(strict_types=1);

require_once __DIR__ . '/00-bootstrap.php';

use Maatify\EventLogging\Factory\EventLoggingProviderFactory;
use Maatify\EventLogging\DiagnosticsTelemetry\Command\RecordDiagnosticsTelemetryCommand;

/**
 * 07 - Diagnostics Telemetry Record
 *
 * Show how to record technical diagnostics telemetry.
 */

$logger = example_logger();
$provider = EventLoggingProviderFactory::createDefault(example_pdo(), example_clock(), $logger);
$diagnosticsTelemetry = $provider->diagnosticsTelemetry();

$command = new RecordDiagnosticsTelemetryCommand(
    eventKey: 'cache_miss',
    severity: 'LOW',
    actorType: 'system',
    actorId: null,
    durationMs: 150,
);

$diagnosticsTelemetry->recordCommand($command);

example_require_no_reports($logger);
echo "Recorded diagnostics telemetry event.\n";
