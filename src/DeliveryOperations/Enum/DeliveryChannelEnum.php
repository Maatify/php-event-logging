<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DeliveryOperations\Enum;

/** Common delivery channels. A command also accepts other text. */
enum DeliveryChannelEnum: string
{
    case EMAIL = 'EMAIL';
    case SMS = 'SMS';
    case PUSH = 'PUSH';
    case WEBHOOK = 'WEBHOOK';
    case QUEUE = 'QUEUE';
}
