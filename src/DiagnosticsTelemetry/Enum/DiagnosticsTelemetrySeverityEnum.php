<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DiagnosticsTelemetry\Enum;

/** Common severities. A host can add others through {@see DiagnosticsTelemetrySeverityInterface} or as text. */
enum DiagnosticsTelemetrySeverityEnum: string implements DiagnosticsTelemetrySeverityInterface
{
    case INFO = 'INFO';
    case WARNING = 'WARNING';
    case ERROR = 'ERROR';
    case CRITICAL = 'CRITICAL';

    public function value(): string
    {
        return $this->value;
    }
}
