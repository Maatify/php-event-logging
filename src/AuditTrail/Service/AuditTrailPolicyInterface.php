<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuditTrail\Service;

use Maatify\EventLogging\AuditTrail\Enum\AuditTrailActorTypeEnum;

/** Rules that the recorder applies before it stores an audit trail event. Implement it to replace the defaults. */
interface AuditTrailPolicyInterface
{
    /** Returns the actor type to record. The recorder cuts it to 32 characters. */
    public function normalizeActorType(string|AuditTrailActorTypeEnum $actorType): string;

    /**
     * Tells whether the encoded metadata may be stored.
     *
     * The recorder replaces rejected metadata with an error marker and still records the event.
     *
     * @param string $json Sanitized metadata as JSON.
     */
    public function validateMetadataSize(string $json): bool;
}
