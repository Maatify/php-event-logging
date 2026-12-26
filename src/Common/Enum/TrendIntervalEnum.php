<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Common\Enum;

/** Length of the periods of a trend. Every period follows the clock and calendar of the time zone of the trend. */
enum TrendIntervalEnum: string
{
    /** Starts at every full hour. */
    case HOUR = 'hour';

    case DAY = 'day';

    /** Starts on Monday. */
    case WEEK = 'week';

    case MONTH = 'month';
}
