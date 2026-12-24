<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuthoritativeAudit\Enum;

/** An actor type that the host defines, for example on its own enum. */
interface AuthoritativeAuditActorTypeInterface
{
    /** Returns the actor type as text. The policy normalizes it before it is recorded. */
    public function value(): string;
}
