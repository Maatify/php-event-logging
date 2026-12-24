<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DeliveryOperations\Service;

use Maatify\EventLogging\DeliveryOperations\Enum\DeliveryActorTypeInterface;

/** Default rules for delivery operations. */
class DeliveryOperationsDefaultPolicy implements DeliveryOperationsPolicyInterface
{
    private const MAX_METADATA_SIZE = 65536; // 64KB

    /**
     * Uppercases the value. Hosts may use actor types beyond the package's own.
     */
    public function normalizeActorType(DeliveryActorTypeInterface|string $actorType): string
    {
        if ($actorType instanceof DeliveryActorTypeInterface) {
            $value = $actorType->value();
        } else {
            $value = $actorType;
        }

        return strtoupper($value);
    }

    /** Accepts up to 65,536 bytes. */
    public function validateMetadataSize(string $json): bool
    {
        return strlen($json) <= self::MAX_METADATA_SIZE;
    }
}
