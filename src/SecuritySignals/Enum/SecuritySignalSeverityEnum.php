<?php

declare(strict_types=1);

namespace Maatify\EventLogging\SecuritySignals\Enum;

/** Supported severities. The default policy records any other text as `INFO`. */
enum SecuritySignalSeverityEnum: string
{
    case INFO = 'INFO';
    case WARNING = 'WARNING';
    case ERROR = 'ERROR';
    case CRITICAL = 'CRITICAL';
}
