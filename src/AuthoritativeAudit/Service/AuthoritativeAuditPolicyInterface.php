<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuthoritativeAudit\Service;

use Maatify\EventLogging\AuthoritativeAudit\Enum\AuthoritativeAuditActorTypeInterface;

/**
 * Rules that the recorder applies before it stores an authoritative audit event. Implement it to replace the
 * defaults.
 */
interface AuthoritativeAuditPolicyInterface
{
    /** Returns the actor type to record. The recorder rejects a blank result and one above 32 characters. */
    public function normalizeActorType(AuthoritativeAuditActorTypeInterface|string $actorType): string;

    /**
     * Tells whether the payload may be stored. The recorder rejects the event when it returns false.
     *
     * @param array<mixed> $payload
     */
    public function validatePayload(array $payload): bool;
}
