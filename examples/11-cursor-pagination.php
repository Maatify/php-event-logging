<?php

declare(strict_types=1);

require_once __DIR__ . '/00-bootstrap.php';

use Maatify\EventLogging\AuditTrail\Repository\Mysql\AuditTrailQueryMysqlRepository;
use Maatify\EventLogging\AuditTrail\Criteria\AuditTrailQueryDTO;

/**
 * 11 - Protected Primitive Cursor Pagination
 *
 * Demonstrate the protected primitive cursor API for compatibility reads.
 * Examples 09 and 10 use the separate Admin Query offset-pagination API.
 */

$repository = new AuditTrailQueryMysqlRepository(example_pdo());
$queryDTO = new AuditTrailQueryDTO(
    cursorOccurredAt: new \DateTimeImmutable(),
    cursorId: 100,
    limit: 10,
);

echo "Attempting to query audit trail with cursor pagination...\n";
$results = $repository->find($queryDTO);
echo sprintf("Fetched %d rows.\n", count($results));
