<?php

declare(strict_types=1);

require_once __DIR__ . '/00-bootstrap.php';

use Maatify\EventLogging\Factory\EventLoggingProviderFactory;
use Maatify\EventLogging\AuthoritativeAudit\Command\RecordAuthoritativeAuditCommand;

/**
 * 03 - Authoritative Audit Record
 *
 * Show how to record a fail-closed authoritative audit event.
 * Note that AuthoritativeAudit is fail-closed, meaning it does NOT use a fallback logger.
 * If the recording boundary fails, an exception will be thrown.
 * The host records in the same transaction as the change, on the same connection, so both are stored or neither is.
 */

// We don't pass the logger to the provider for Authoritative Audit
$pdo = example_pdo();
$provider = EventLoggingProviderFactory::createDefault($pdo, example_clock());
$authoritativeAudit = $provider->authoritativeAudit();

$command = new RecordAuthoritativeAuditCommand(
    action: 'role.assign',
    targetType: 'user',
    targetId: 123,
    riskLevel: 'HIGH',
    actorType: 'admin',
    actorId: 1,
    payload: ['role' => 'superuser'],
    correlationId: 'abc-123',
);

echo "Attempting to record authoritative audit...\n";

$pdo->beginTransaction();

try {
    // ... the host changes the role here ...
    $authoritativeAudit->recordCommand($command);
    $pdo->commit();
    echo "Recorded authoritative audit successfully.\n";
} catch (Throwable $e) {
    // The event was not stored, so the change must not be stored either.
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    // The message can contain data of the event, so report only the class.
    fwrite(STDERR, "Failed to record authoritative audit: " . $e::class . "\n");
    exit(1);
}
