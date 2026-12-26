<?php

declare(strict_types=1);

namespace Maatify\EventLogging\SecuritySignals\Service;

use Maatify\EventLogging\SecuritySignals\Enum\SecuritySignalActorTypeEnum;
use Maatify\EventLogging\SecuritySignals\Enum\SecuritySignalSeverityEnum;

/** Default rules for security signals. */
class SecuritySignalsDefaultPolicy implements SecuritySignalsPolicyInterface
{
    private const MAX_METADATA_SIZE = 65535;

    /** Uppercases text and keeps an unlisted actor type. Blank text becomes `ANONYMOUS`. */
    public function normalizeActorType(string|SecuritySignalActorTypeEnum $actorType): string
    {
        if ($actorType instanceof SecuritySignalActorTypeEnum) {
            return $actorType->value;
        }

        return trim($actorType) === '' ? SecuritySignalActorTypeEnum::ANONYMOUS->value : strtoupper($actorType);
    }

    /** Uppercases text and keeps an unlisted severity. Blank text becomes `INFO`. */
    public function normalizeSeverity(string|SecuritySignalSeverityEnum $severity): string
    {
        if ($severity instanceof SecuritySignalSeverityEnum) {
            return $severity->value;
        }

        return trim($severity) === '' ? SecuritySignalSeverityEnum::INFO->value : strtoupper($severity);
    }

    /** Accepts up to 65,535 bytes. */
    public function validateMetadataSize(string $json): bool
    {
        return strlen($json) <= self::MAX_METADATA_SIZE;
    }
}
