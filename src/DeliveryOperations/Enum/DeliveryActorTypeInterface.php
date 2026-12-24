<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DeliveryOperations\Enum;

/** An actor type that the host defines, for example on its own enum. */
interface DeliveryActorTypeInterface
{
    /** Returns the actor type as text. The policy normalizes it before it is recorded. */
    public function value(): string;
}
