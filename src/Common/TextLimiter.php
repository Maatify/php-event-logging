<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Common;

/**
 * Fits free text into a character-limited `utf8mb4` column.
 *
 * @internal
 */
final class TextLimiter
{
    /**
     * Replaces invalid UTF-8 and cuts the value to at most `$limit` characters, never inside a character.
     *
     * @param positive-int $limit Maximum length in characters, not bytes.
     */
    public static function limit(string $value, int $limit): string
    {
        return mb_substr(mb_scrub($value, 'UTF-8'), 0, $limit, 'UTF-8');
    }

    /**
     * Applies {@see self::limit()} and keeps null as null.
     *
     * @param positive-int $limit Maximum length in characters, not bytes.
     */
    public static function limitNullable(?string $value, int $limit): ?string
    {
        return $value === null ? null : self::limit($value, $limit);
    }
}
