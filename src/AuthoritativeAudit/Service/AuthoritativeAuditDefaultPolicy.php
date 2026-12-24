<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuthoritativeAudit\Service;

use Maatify\EventLogging\AuthoritativeAudit\Enum\AuthoritativeAuditActorTypeInterface;

/** Default rules for authoritative audit events. */
class AuthoritativeAuditDefaultPolicy implements AuthoritativeAuditPolicyInterface
{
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
     * Rejects a payload with `password`, `secret` or `token` in an array key, including keys of nested arrays.
     *
     * It does not inspect values or the properties of objects, so the host must not pass secrets there.
     *
     * @param array<mixed> $payload
     */
    public function validatePayload(array $payload): bool
    {
        return $this->scanForSecrets($payload);
    }

    /**
     * Returns false when a key of the array or of a nested array looks like a secret.
     *
     * @param array<mixed> $data
     */
    private function scanForSecrets(array $data): bool
    {
        foreach ($data as $key => $value) {
            if (is_string($key)) {
                $lowerKey = strtolower($key);
                if (str_contains($lowerKey, 'password')
                    || str_contains($lowerKey, 'secret')
                    || str_contains($lowerKey, 'token')) {
                    return false;
                }
            }
            if (is_array($value)) {
                if (!$this->scanForSecrets($value)) {
                    return false;
                }
            }
        }
        return true;
    }
}
