<?php

declare(strict_types=1);

namespace Maatify\EventLogging\BehaviorTrace\Exception;

use Maatify\EventLogging\Exception\EventLoggingExceptionInterface;
use Maatify\Exceptions\Exception\Validation\InvalidArgumentMaatifyException;

/**
 * Rejects an invalid behavior trace command value or primitive query.
 */
final class BehaviorTraceInvalidArgumentException extends InvalidArgumentMaatifyException implements EventLoggingExceptionInterface
{
    public static function incompleteCursor(): self
    {
        return new self('Both cursorOccurredAt and cursorId are required to continue a page.');
    }
}
