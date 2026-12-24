<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DeliveryOperations\Enum;

/** Common kinds of asynchronous work. A command also accepts other text. */
enum DeliveryOperationTypeEnum: string
{
    case NOTIFICATION = 'NOTIFICATION';
    case JOB = 'JOB';
    case EXPORT = 'EXPORT';
    case WEBHOOK_DISPATCH = 'WEBHOOK_DISPATCH';
    case IMPORT = 'IMPORT';
}
