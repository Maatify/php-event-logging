<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Exception;

use Maatify\Exceptions\Contracts\ErrorCodeInterface;
use Maatify\Exceptions\Enum\ErrorCodeEnum;
use Maatify\Exceptions\Exception\System\SystemMaatifyException;
use Throwable;

/**
 * A stored row lacks a value that its schema requires.
 *
 * Repositories translate it to their domain storage exception and keep it as the previous throwable.
 *
 * @internal
 */
final class RowHydrationException extends SystemMaatifyException implements EventLoggingExceptionInterface
{
    public static function invalidColumn(string $column, ?Throwable $previous = null): self
    {
        return new self(
            message: sprintf('Column "%s" is missing or invalid.', $column),
            previous: $previous,
        );
    }

    protected function defaultErrorCode(): ErrorCodeInterface
    {
        return ErrorCodeEnum::MAATIFY_ERROR;
    }
}
