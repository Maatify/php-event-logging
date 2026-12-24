<?php

declare(strict_types=1);

namespace Maatify\EventLogging\SecuritySignals\Service;

use Maatify\EventLogging\SecuritySignals\Enum\SecuritySignalActorTypeEnum;
use Maatify\EventLogging\SecuritySignals\Enum\SecuritySignalSeverityEnum;

/** Rules that the recorder applies before it stores a security signal. Implement it to replace the defaults. */
interface SecuritySignalsPolicyInterface
{
    /** Returns the actor type to record. The recorder cuts it to 32 characters. */
    public function normalizeActorType(string|SecuritySignalActorTypeEnum $actorType): string;

    /**
     * Returns the severity to record. The recorder cuts it to 16 characters. It also reports a text value that this
     * method replaced with another severity.
     */
    public function normalizeSeverity(string|SecuritySignalSeverityEnum $severity): string;

    /**
     * Tells whether the encoded metadata may be stored.
     *
     * The recorder replaces rejected metadata with an error marker and still records the event.
     *
     * @param string $json Sanitized metadata as JSON.
     */
    public function validateMetadataSize(string $json): bool;
}
