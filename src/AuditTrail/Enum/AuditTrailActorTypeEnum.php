<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuditTrail\Enum;

/** Supported actor types. The default policy records any other text as `ANONYMOUS`. */
enum AuditTrailActorTypeEnum: string
{
    case SYSTEM = 'SYSTEM';
    case ADMIN = 'ADMIN';
    case USER = 'USER';
    case SERVICE = 'SERVICE';
    case API_CLIENT = 'API_CLIENT';
    case ANONYMOUS = 'ANONYMOUS';
}
