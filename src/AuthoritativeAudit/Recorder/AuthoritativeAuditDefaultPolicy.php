<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuthoritativeAudit\Recorder;

use Maatify\EventLogging\AuthoritativeAudit\Contract\AuthoritativeAuditPolicyInterface;
use Maatify\EventLogging\AuthoritativeAudit\Enum\AuthoritativeAuditActorTypeInterface;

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
     * @param array<mixed> $payload
     */
    public function validatePayload(array $payload): bool
    {
        return $this->scanForSecrets($payload);
    }

    /**
     * @param array<mixed> $data
     */
    private function scanForSecrets(array $data): bool
    {
        foreach ($data as $key => $value) {
            if (is_string($key)) {
                $lowerKey = strtolower($key);
                if (str_contains($lowerKey, 'password') ||
                    str_contains($lowerKey, 'secret') ||
                    str_contains($lowerKey, 'token')) {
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
