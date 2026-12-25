<?php

declare(strict_types=1);

require_once __DIR__ . '/00-bootstrap.php';

use Maatify\EventLogging\AuditTrail\Command\RecordAuditTrailCommand;
use Maatify\EventLogging\AuditTrail\Repository\Mysql\AuditTrailWriterMysqlRepository;
use Maatify\EventLogging\AuditTrail\Service\AuditTrailRecorder;

/**
 * 13 - PSR Fallback Logger
 *
 * Demonstrate fail-open behavior with a PSR-3 fallback logger.
 */

// We create an explicitly failing mock PDO because this script intentionally exercises a failing writer path.
class FailingMockPdo extends \PDO
{
    public function __construct() {}
    /** @param array<mixed> $options */
    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        throw new \PDOException("Simulated connection/query failure");
    }
}
$failingPdo = new FailingMockPdo();

$repository = new AuditTrailWriterMysqlRepository($failingPdo);

$recorder = new AuditTrailRecorder(
    writer: $repository,
    clock: example_clock(),
    fallbackLogger: example_logger(),
);

$command = new RecordAuditTrailCommand(
    eventKey: 'customer.view',
    actorType: 'user',
    actorId: 1,
    entityType: 'customer',
    entityId: 1,
);

echo "Attempting to record event through a failing writer...\n";
// This should NOT throw an exception, it should be swallowed and sent to the fallback logger.
$recorder->recordCommand($command);
echo "Script finished without fatal exception.\n";
