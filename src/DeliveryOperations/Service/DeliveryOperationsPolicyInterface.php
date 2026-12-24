<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DeliveryOperations\Service;

use Maatify\EventLogging\DeliveryOperations\Enum\DeliveryActorTypeInterface;

/** Rules that the recorder applies before it stores a delivery operation. Implement it to replace the defaults. */
interface DeliveryOperationsPolicyInterface
{
    /**
     * Returns the actor type to record. The recorder cuts it to 32 characters. An empty result is recorded as no actor
     * type.
     */
    public function normalizeActorType(DeliveryActorTypeInterface|string $actorType): string;
    /**
     * Tells whether the encoded metadata may be stored.
     *
     * The recorder replaces rejected metadata with an error marker and still records the event.
     *
     * @param string $json Sanitized metadata as JSON.
     */
    public function validateMetadataSize(string $json): bool;
}
