<?php

declare(strict_types=1);

namespace Maatify\EventLogging\BehaviorTrace\Service;

use Maatify\EventLogging\BehaviorTrace\Enum\BehaviorTraceActorTypeEnum;
use Maatify\EventLogging\BehaviorTrace\Enum\BehaviorTraceActorTypeInterface;
use Maatify\EventLogging\Common\TextLimiter;

/** Default rules for behavior trace events. */
class BehaviorTraceDefaultPolicy implements BehaviorTracePolicyInterface
{
    private const MAX_ACTOR_TYPE_LENGTH = 32;

    /**
     * Uppercases the value, replaces characters other than `A-Z`, `0-9`, `_`, `.`, `:` and `-` with `_`, and cuts it
     * to 32.
     *
     * An empty value becomes `ANONYMOUS`. Any other value is kept, even when the package enum does not list it.
     */
    public function normalizeActorType(string|BehaviorTraceActorTypeInterface $actorType): BehaviorTraceActorTypeInterface
    {
        if ($actorType instanceof BehaviorTraceActorTypeInterface) {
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
            return BehaviorTraceActorTypeEnum::ANONYMOUS;
        }

        // 4. Enforce Length (Max 32)
        if (strlen($value) > self::MAX_ACTOR_TYPE_LENGTH) {
            $value = substr($value, 0, self::MAX_ACTOR_TYPE_LENGTH);
        }

        // 5. Return Enum if exists
        $enum = BehaviorTraceActorTypeEnum::tryFrom($value);
        if ($enum) {
            return $enum;
        }

        // 6. Return Ad-hoc Implementation
        return new class ($value) implements BehaviorTraceActorTypeInterface {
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
