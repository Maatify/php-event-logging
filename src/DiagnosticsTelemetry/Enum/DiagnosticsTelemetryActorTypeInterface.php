<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DiagnosticsTelemetry\Enum;

/** An actor type from the package enum or from the host. */
interface DiagnosticsTelemetryActorTypeInterface
{
    /** Returns the actor type as text. The policy normalizes it before it is recorded. */
    public function value(): string;
}
