<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuditTrail\Service;

use Maatify\EventLogging\AuditTrail\Enum\AuditTrailActorTypeEnum;

/** Default rules for audit trail events. */
class AuditTrailDefaultPolicy implements AuditTrailPolicyInterface
{
    private const MAX_METADATA_SIZE = 65535;

    /** Accepts the {@see AuditTrailActorTypeEnum} values in any letter case. Any other text becomes `ANONYMOUS`. */
    public function normalizeActorType(string|AuditTrailActorTypeEnum $actorType): string
    {
        if ($actorType instanceof AuditTrailActorTypeEnum) {
            return $actorType->value;
        }

        // Try to match string to Enum case
        $upper = strtoupper($actorType);
        $case = AuditTrailActorTypeEnum::tryFrom($upper);

        return $case ? $case->value : AuditTrailActorTypeEnum::ANONYMOUS->value;
    }

    /** Accepts up to 65,535 bytes. */
    public function validateMetadataSize(string $json): bool
    {
        return strlen($json) <= self::MAX_METADATA_SIZE;
    }
}
