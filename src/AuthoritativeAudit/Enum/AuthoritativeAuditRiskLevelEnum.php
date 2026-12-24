<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuthoritativeAudit\Enum;

/** Supported risk levels. The recorder accepts them as text in any letter case and rejects any other value. */
enum AuthoritativeAuditRiskLevelEnum: string
{
    case LOW = 'LOW';
    case MEDIUM = 'MEDIUM';
    case HIGH = 'HIGH';
    case CRITICAL = 'CRITICAL';
}
