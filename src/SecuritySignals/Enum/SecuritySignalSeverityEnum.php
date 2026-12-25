<?php

declare(strict_types=1);

namespace Maatify\EventLogging\SecuritySignals\Enum;

/** Common severities. A host can use others as text. */
enum SecuritySignalSeverityEnum: string
{
    case INFO = 'INFO';
    case WARNING = 'WARNING';
    case ERROR = 'ERROR';
    case CRITICAL = 'CRITICAL';
}
