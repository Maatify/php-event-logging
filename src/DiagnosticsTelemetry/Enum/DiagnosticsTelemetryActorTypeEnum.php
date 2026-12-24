<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DiagnosticsTelemetry\Enum;

/** Common actor types. A host can add others through {@see DiagnosticsTelemetryActorTypeInterface} or as text. */
enum DiagnosticsTelemetryActorTypeEnum: string implements DiagnosticsTelemetryActorTypeInterface
{
    case SYSTEM = 'SYSTEM';
    case ADMIN = 'ADMIN';
    case USER = 'USER';
    case SERVICE = 'SERVICE';
    case API_CLIENT = 'API_CLIENT';
    case ANONYMOUS = 'ANONYMOUS';

    public function value(): string
    {
        return $this->value;
    }
}
