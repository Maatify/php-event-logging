<?php

declare(strict_types=1);

namespace Maatify\EventLogging\BehaviorTrace\Exception;

use Maatify\EventLogging\Exception\EventLoggingExceptionInterface;
use Maatify\Exceptions\Contracts\ErrorCodeInterface;
use Maatify\Exceptions\Enum\ErrorCodeEnum;
use Maatify\Exceptions\Exception\System\SystemMaatifyException;

/**
 * A behavior trace event could not be written, read, moved or deleted.
 *
 * The recorder catches it. Queries and the archiver let it reach the caller. The archiver also throws it when it cannot
 * use the connection or the archive table.
 */
final class BehaviorTraceStorageException extends SystemMaatifyException implements EventLoggingExceptionInterface
{
    protected function defaultErrorCode(): ErrorCodeInterface
    {
        return ErrorCodeEnum::MAATIFY_ERROR;
    }
}
