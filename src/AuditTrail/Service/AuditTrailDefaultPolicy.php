<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuditTrail\Service;

use Maatify\EventLogging\AuditTrail\Enum\AuditTrailActorTypeEnum;

/** Default rules for audit trail events. */
class AuditTrailDefaultPolicy implements AuditTrailPolicyInterface
{
    private const MAX_METADATA_SIZE = 65535;

    /** Uppercases text and keeps an unlisted actor type. Blank text becomes `ANONYMOUS`. */
    public function normalizeActorType(string|AuditTrailActorTypeEnum $actorType): string
    {
        if ($actorType instanceof AuditTrailActorTypeEnum) {
            return $actorType->value;
        }

        return trim($actorType) === '' ? AuditTrailActorTypeEnum::ANONYMOUS->value : strtoupper($actorType);
    }

    /** Accepts up to 65,535 bytes. */
    public function validateMetadataSize(string $json): bool
    {
        return strlen($json) <= self::MAX_METADATA_SIZE;
    }
}
