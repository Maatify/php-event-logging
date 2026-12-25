<?php

declare(strict_types=1);

require_once __DIR__ . '/00-bootstrap.php';

use Maatify\EventLogging\AuditTrail\Service\AuditTrailPolicyInterface;
use Maatify\EventLogging\AuditTrail\Enum\AuditTrailActorTypeEnum;
use Maatify\EventLogging\AuditTrail\Repository\Mysql\AuditTrailWriterMysqlRepository;
use Maatify\EventLogging\AuditTrail\Service\AuditTrailRecorder;

/**
 * 12 - Custom Policy
 *
 * Show how to create and inject a custom policy.
 */

/** Policy of a host that stores actor types in upper case and accepts at most 1 KB of metadata. */
class MyCustomAuditTrailPolicy implements AuditTrailPolicyInterface
{
    public function normalizeActorType(string|AuditTrailActorTypeEnum $actorType): string
    {
        // Custom logic: always return uppercase string
        $val = $actorType instanceof AuditTrailActorTypeEnum ? $actorType->value : $actorType;
        return strtoupper(trim($val));
    }

    public function validateMetadataSize(string $json): bool
    {
        // Custom logic: very strict 1KB limit
        return strlen($json) <= 1024;
    }
}

$repository = new AuditTrailWriterMysqlRepository(example_pdo());
$customPolicy = new MyCustomAuditTrailPolicy();

$recorder = new AuditTrailRecorder(
    writer: $repository,
    clock: example_clock(),
    fallbackLogger: null,
    policy: $customPolicy,
);

echo "Instantiated AuditTrailRecorder with custom policy.\n";
