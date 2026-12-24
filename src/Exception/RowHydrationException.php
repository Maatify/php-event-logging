<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Exception;

use Maatify\Exceptions\Contracts\ErrorCodeInterface;
use Maatify\Exceptions\Enum\ErrorCodeEnum;
use Maatify\Exceptions\Exception\System\SystemMaatifyException;

/**
 * A stored row lacks a value that its schema requires, or holds one that PHP cannot represent.
 *
 * Repositories translate it to their domain storage exception and keep it as the previous throwable.
 *
 * @internal
 */
final class RowHydrationException extends SystemMaatifyException implements EventLoggingExceptionInterface
{
    public static function invalidColumn(string $column): self
    {
        return new self(sprintf('Column "%s" is missing or invalid.', $column));
    }

    protected function defaultErrorCode(): ErrorCodeInterface
    {
        return ErrorCodeEnum::MAATIFY_ERROR;
    }
}
