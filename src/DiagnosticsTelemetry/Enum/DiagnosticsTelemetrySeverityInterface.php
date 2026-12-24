<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DiagnosticsTelemetry\Enum;

/** A severity from the package enum or from the host. */
interface DiagnosticsTelemetrySeverityInterface
{
    /** Returns the severity as text. The default policy replaces invalid UTF-8 and cuts it to 16 characters. */
    public function value(): string;
}
