<?php

declare(strict_types=1);

require_once __DIR__ . '/00-bootstrap.php';

use Maatify\EventLogging\BehaviorTrace\Repository\Mysql\BehaviorTraceWriterMysqlRepository;
use Maatify\EventLogging\BehaviorTrace\Service\BehaviorTraceRecorder;

/**
 * 02 - Manual Wiring
 *
 * Demonstrates how to wire a single domain manually without using the factory.
 */

$writer = new BehaviorTraceWriterMysqlRepository(example_pdo());
$recorder = new BehaviorTraceRecorder(
    writer: $writer,
    clock: example_clock(),
    fallbackLogger: example_logger(),
    policy: null, // The recorder will instantiate the default policy internally if null is provided
);

echo "Manually wired BehaviorTraceRecorder successfully.\n";
