<?php

declare(strict_types=1);

namespace Maatify\EventLogging\SecuritySignals\Service;

use Maatify\EventLogging\SecuritySignals\Enum\SecuritySignalActorTypeEnum;
use Maatify\EventLogging\SecuritySignals\Enum\SecuritySignalSeverityEnum;

/** Default rules for security signals. */
class SecuritySignalsDefaultPolicy implements SecuritySignalsPolicyInterface
{
    private const MAX_METADATA_SIZE = 65535;

    /** Accepts the {@see SecuritySignalActorTypeEnum} values in any letter case. Any other text becomes `ANONYMOUS`. */
    public function normalizeActorType(string|SecuritySignalActorTypeEnum $actorType): string
    {
        if ($actorType instanceof SecuritySignalActorTypeEnum) {
            return $actorType->value;
        }

        // Try to match string to Enum case
        $upper = strtoupper($actorType);
        $case = SecuritySignalActorTypeEnum::tryFrom($upper);

        return $case ? $case->value : SecuritySignalActorTypeEnum::ANONYMOUS->value;
    }

    /** Accepts the {@see SecuritySignalSeverityEnum} values in any letter case. Any other text becomes `INFO`. */
    public function normalizeSeverity(string|SecuritySignalSeverityEnum $severity): string
    {
        if ($severity instanceof SecuritySignalSeverityEnum) {
            return $severity->value;
        }

        $upper = strtoupper($severity);
        $case = SecuritySignalSeverityEnum::tryFrom($upper);

        return $case ? $case->value : SecuritySignalSeverityEnum::INFO->value;
    }

    /** Accepts up to 65,535 bytes. */
    public function validateMetadataSize(string $json): bool
    {
        return strlen($json) <= self::MAX_METADATA_SIZE;
    }
}
