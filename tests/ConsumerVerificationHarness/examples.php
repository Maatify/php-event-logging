<?php

declare(strict_types=1);

require __DIR__ . '/consumer.php';

/**
 * Runs every example as its own process against the installed package.
 *
 * Fail-open domains hide a storage failure from the exit code, so each example is also checked by the rows it
 * stores. An example that is missing from this list fails the run.
 */
$expected = [
    '01-factory-provider.php' => ['EventLoggingProvider set up successfully', []],
    '02-manual-wiring.php' => ['Manually wired BehaviorTraceRecorder', []],
    '03-authoritative-audit-record.php' => ['Recorded authoritative audit', [
        'maa_event_logging_authoritative_audit_outbox' => 1,
        'maa_event_logging_authoritative_audit_pending' => 1,
    ]],
    '04-audit-trail-record.php' => ['Recorded audit trail events', ['maa_event_logging_audit_trail' => 2]],
    '05-security-signal-record.php' => ['Recorded security signal', ['maa_event_logging_security_signals' => 1]],
    '06-behavior-trace-record.php' => ['Recorded behavior trace', ['maa_event_logging_behavior_trace' => 1]],
    '07-diagnostics-telemetry-record.php' => ['Recorded diagnostics telemetry', ['maa_event_logging_diagnostics_telemetry' => 1]],
    '08-delivery-operation-record.php' => ['Recorded delivery operation', ['maa_event_logging_delivery_operations' => 1]],
    '09-admin-read-audit-trail.php' => ['Found 2 page items (page 1/1', []],
    '10-admin-read-authoritative-audit.php' => ['Found 0 page items', []],
    '11-cursor-pagination.php' => [implode("\n", [
        // Example 04 stored customer.view and then customer.export. Each must arrive in its own batch, newest first.
        '- Batch 1, audit trail event: customer.export',
        '- Batch 2, audit trail event: customer.view',
        'Fetched 2 rows, newest first.',
        '- Behavior trace event: customer.update',
        'Read 1 rows, oldest first.',
    ]), []],
    '12-custom-policy.php' => ['Instantiated AuditTrailRecorder with custom policy', []],
    '13-psr-fallback-logger.php' => ['Script finished without fatal exception', []],
    '14-di-bindings.php' => ["Service\\BehaviorTraceRecorder\nResolved Maatify\\EventLogging\\AuditTrail\\Service\\AuditTrailReader", []],
    '15-request-context.php' => ['Recorded two events of one request', [
        'maa_event_logging_behavior_trace' => 1,
        'maa_event_logging_delivery_operations' => 1,
    ]],
    // Example 03 stored the event that this one copies.
    '16-outbox-worker.php' => ["Copied 1 events, 0 failed, 0 still wait.\n- role.assign (HIGH)", [
        'maa_event_logging_authoritative_audit_log' => 1,
        'maa_event_logging_authoritative_audit_pending' => -1,
    ]],
    // Example 04 stored both events.
    '17-audit-trail-report.php' => ["Counted 2 events of 1 actors.\n- customer.export: 1\n- customer.view: 1\nDays: 7\n", []],
    // The events of example 04 are new, so nothing is moved.
    '18-archive.php' => ["Moved 0 events to the archive.\nDeleted 0 archived events.\nFound 2 events in both tables.", []],
];

/** @return array{int, string} The exit status and everything the example printed. */
function harnessRunExample(string $file): array
{
    $lines = [];
    $command = [PHP_BINARY, '-d', 'error_reporting=-1', '-d', 'display_errors=stderr', __DIR__ . "/examples/{$file}"];
    exec(implode(' ', array_map(escapeshellarg(...), $command)) . ' 2>&1', $lines, $status);

    return [$status, implode("\n", $lines)];
}

$files = array_map(basename(...), glob(__DIR__ . '/examples/*.php') ?: []);
harnessExpect(['00-bootstrap.php', ...array_keys($expected)], $files, 'example files');

$pdo = harnessPdo();
harnessInstallSchema($pdo);

try {
    foreach (['DB_DSN' => 'DSN', 'DB_USER' => 'USER', 'DB_PASSWORD' => 'PASSWORD'] as $name => $suffix) {
        putenv($name . '=' . harnessEnvironment("EVENT_LOGGING_TEST_MYSQL_{$suffix}"));
    }

    foreach ($expected as $file => [$text, $newRows]) {
        $before = harnessRowCounts($pdo);
        [$status, $output] = harnessRunExample($file);

        harnessExpect(0, $status, "exit status of {$file} ({$output})");
        harnessExpect(true, str_contains($output, $text), "output of {$file} ({$output})");
        harnessExpect($file === '13-psr-fallback-logger.php', str_contains($output, 'FALLBACK LOGGER'), "fallback use in {$file} ({$output})");
        harnessExpect(false, preg_match('/\b(Warning|Notice|Deprecated|Fatal error)\b: /', $output) === 1, "PHP diagnostics in {$file} ({$output})");

        $added = [];
        foreach (harnessRowCounts($pdo) as $table => $count) {
            if ($count !== $before[$table]) {
                $added[$table] = $count - $before[$table];
            }
        }
        harnessExpect($newRows, $added, "rows stored by {$file}");
    }

    // With a working connection but no tables, every example that stores or reads must fail and must not claim success.
    harnessDropSchema($pdo);
    foreach ([...array_slice(array_keys($expected), 2, 9), '15-request-context.php', '16-outbox-worker.php', '17-audit-trail-report.php', '18-archive.php'] as $file) {
        [$status, $output] = harnessRunExample($file);
        harnessExpect(false, $status === 0, "success status of {$file} without tables ({$output})");
        harnessExpect(false, str_contains($output, $expected[$file][0]), "success message of {$file} without tables ({$output})");
    }
    harnessExpect(0, harnessRunExample('13-psr-fallback-logger.php')[0], 'exit status of the intended fail-open example');

    echo 'All ' . count($expected) . " examples ran successfully, and 13 of them failed as expected without tables.\n";
} finally {
    harnessDropSchema($pdo);
}
