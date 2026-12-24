<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuthoritativeAudit\Exception;

use Maatify\EventLogging\Exception\EventLoggingExceptionInterface;
use Maatify\Exceptions\Contracts\ErrorCodeInterface;
use Maatify\Exceptions\Enum\ErrorCodeEnum;
use Maatify\Exceptions\Exception\System\SystemMaatifyException;
use Throwable;

/**
 * The pagination library rejected the query or configuration that the package built.
 *
 * Database failures and invalid rows use {@see AuthoritativeAuditStorageException} instead.
 */
final class AuthoritativeAuditAdminQueryExecutionException extends SystemMaatifyException implements EventLoggingExceptionInterface
{
    /** Keeps the rejection as the previous throwable. */
    public static function executionFailed(Throwable $previous): self
    {
        return new self(
            message: 'AuthoritativeAudit Admin Query execution failed: ' . $previous->getMessage(),
            previous: $previous,
        );
    }

    protected function defaultErrorCode(): ErrorCodeInterface
    {
        return ErrorCodeEnum::MAATIFY_ERROR;
    }
}
