<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DiagnosticsTelemetry\Service;

use Maatify\EventLogging\Common\TextLimiter;
use Maatify\EventLogging\DiagnosticsTelemetry\Enum\DiagnosticsTelemetryActorTypeEnum;
use Maatify\EventLogging\DiagnosticsTelemetry\Enum\DiagnosticsTelemetryActorTypeInterface;
use Maatify\EventLogging\DiagnosticsTelemetry\Enum\DiagnosticsTelemetrySeverityEnum;
use Maatify\EventLogging\DiagnosticsTelemetry\Enum\DiagnosticsTelemetrySeverityInterface;

/** Default rules for diagnostics telemetry events. */
class DiagnosticsTelemetryDefaultPolicy implements DiagnosticsTelemetryPolicyInterface
{
    private const MAX_ACTOR_TYPE_LENGTH = 32;
    private const MAX_SEVERITY_LENGTH = 16;

    /**
     * Uppercases the value, replaces characters other than `A-Z`, `0-9`, `_`, `.`, `:` and `-` with `_`, and cuts it
     * to 32.
     *
     * An empty value becomes `ANONYMOUS`. Any other value is kept, even when the package enum does not list it.
     */
    public function normalizeActorType(string|DiagnosticsTelemetryActorTypeInterface $actorType): DiagnosticsTelemetryActorTypeInterface
    {
        if ($actorType instanceof DiagnosticsTelemetryActorTypeInterface) {
            $value = $actorType->value();
        } else {
            $value = $actorType;
        }

        // 1. Enforce Uppercase
        $value = strtoupper($value);

        // 2. Sanitize characters: Replace each character that is NOT in [A-Z0-9_.:-], or is invalid UTF-8, with '_'
        $value = (string) preg_replace('/[^A-Z0-9_.:-]/u', '_', TextLimiter::scrub($value));

        // 3. Fallback for empty value
        if ($value === '') {
            return DiagnosticsTelemetryActorTypeEnum::ANONYMOUS;
        }

        // 4. Enforce Length (Max 32)
        if (strlen($value) > self::MAX_ACTOR_TYPE_LENGTH) {
            $value = substr($value, 0, self::MAX_ACTOR_TYPE_LENGTH);
        }

        // 5. Return Enum if exists
        $enum = DiagnosticsTelemetryActorTypeEnum::tryFrom($value);
        if ($enum) {
            return $enum;
        }

        // 6. Return Ad-hoc Implementation
        return new class ($value) implements DiagnosticsTelemetryActorTypeInterface {
            public function __construct(private readonly string $val) {}
            public function value(): string
            {
                return $this->val;
            }
        };
    }

    /**
     * Uppercases text, replaces invalid UTF-8 and cuts it to 16 characters. An unlisted severity is kept.
     *
     * The value of a severity object gets the same treatment, except that it is not uppercased.
     */
    public function normalizeSeverity(string|DiagnosticsTelemetrySeverityInterface $severity): DiagnosticsTelemetrySeverityInterface
    {
        if ($severity instanceof DiagnosticsTelemetrySeverityInterface) {
            $value = TextLimiter::limit($severity->value(), self::MAX_SEVERITY_LENGTH);
            if ($value === $severity->value()) {
                return $severity;
            }
        } else {
            $value = TextLimiter::limit(strtoupper($severity), self::MAX_SEVERITY_LENGTH);
        }

        $enum = DiagnosticsTelemetrySeverityEnum::tryFrom($value);
        if ($enum) {
            return $enum;
        }

        // Ad-hoc severity for unknown values from DB or input
        return new class ($value) implements DiagnosticsTelemetrySeverityInterface {
            public function __construct(private readonly string $val) {}
            public function value(): string
            {
                return $this->val;
            }
        };
    }

    /** Accepts up to 65,536 bytes. */
    public function validateMetadataSize(string $json): bool
    {
        return strlen($json) <= 65536;
    }
}
