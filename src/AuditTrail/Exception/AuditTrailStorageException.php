<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuditTrail\Exception;

use Maatify\EventLogging\Exception\EventLoggingExceptionInterface;
use Maatify\Exceptions\Contracts\ErrorCodeInterface;
use Maatify\Exceptions\Enum\ErrorCodeEnum;
use Maatify\Exceptions\Exception\System\SystemMaatifyException;

/**
 * An audit trail event could not be written or read.
 *
 * The recorder catches it. Queries let it reach the caller.
 */
final class AuditTrailStorageException extends SystemMaatifyException implements EventLoggingExceptionInterface
{
    protected function defaultErrorCode(): ErrorCodeInterface
    {
        return ErrorCodeEnum::MAATIFY_ERROR;
    }
}
