<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuthoritativeAudit\Exception;

use Maatify\EventLogging\Exception\EventLoggingExceptionInterface;
use Maatify\Exceptions\Exception\Validation\InvalidArgumentMaatifyException;

/**
 * Rejects an invalid authoritative audit command value or primitive query.
 */
final class AuthoritativeAuditInvalidArgumentException extends InvalidArgumentMaatifyException implements EventLoggingExceptionInterface
{
    /** Only one of the two cursor values was given. */
    public static function incompleteCursor(): self
    {
        return new self('Both cursorOccurredAt and cursorId are required to continue a page.');
    }
}
