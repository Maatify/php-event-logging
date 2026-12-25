<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuthoritativeAudit\Service;

use Maatify\EventLogging\AuthoritativeAudit\Enum\AuthoritativeAuditActorTypeInterface;
use Maatify\EventLogging\Common\SecretKeyName;

/** Default rules for authoritative audit events. */
class AuthoritativeAuditDefaultPolicy implements AuthoritativeAuditPolicyInterface
{
    /** Nested levels that a MySQL JSON column accepts. */
    private const int MAX_DEPTH = 100;

    /**
     * Uppercases the value. Hosts may use actor types beyond the package's own.
     */
    public function normalizeActorType(AuthoritativeAuditActorTypeInterface|string $actorType): string
    {
        if ($actorType instanceof AuthoritativeAuditActorTypeInterface) {
            $value = $actorType->value();
        } else {
            $value = $actorType;
        }

        return strtoupper($value);
    }

    /**
     * Rejects a payload with `password`, `secret` or `token` in an array key, or with a key that names a one-time code or
     * a session secret, such as `otp` or `session_id`, unless its value is a boolean or null. Keys of nested arrays count
     * too. Also rejects a payload whose arrays have more than 100 nested levels, as an array that contains itself always
     * has.
     *
     * It does not inspect values or the properties of objects, so the host must not pass secrets there.
     *
     * @param array<mixed> $payload
     */
    public function validatePayload(array $payload): bool
    {
        return $this->isAcceptable($payload, 1);
    }

    /** @param array<mixed> $data */
    private function isAcceptable(array $data, int $depth): bool
    {
        if ($depth > self::MAX_DEPTH) {
            return false;
        }

        foreach ($data as $key => $value) {
            if (is_string($key)) {
                $lowerKey = strtolower($key);
                if (str_contains($lowerKey, 'password')
                    || str_contains($lowerKey, 'secret')
                    || str_contains($lowerKey, 'token')
                    || SecretKeyName::holdsSecret($key, $value)) {
                    return false;
                }
            }
            if (is_array($value) && !$this->isAcceptable($value, $depth + 1)) {
                return false;
            }
        }

        return true;
    }
}
