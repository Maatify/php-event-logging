<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Common;

use JsonException;

/** Removes credentials and sensitive values from URLs before they are logged. */
final class UrlSanitizer
{
    /**
     * Redacts credentials and sensitive query values, including nested ones, and drops the fragment.
     *
     * A URL that cannot be parsed, or whose query exceeds the limits of {@see MetadataSanitizer::sanitize()}, is
     * redacted completely, because its secrets cannot be located.
     *
     * @param list<string> $sensitiveKeys Case-insensitive parts of the query keys to redact.
     */
    public static function sanitize(string $url, array $sensitiveKeys = ['token', 'secret', 'password', 'key', 'signature']): string
    {
        $parts = parse_url($url);
        if ($parts === false) {
            return '[redacted]';
        }

        $base = preg_split('/[?#]/', $url, 2)[0] ?? '';
        if (isset($parts['user']) || isset($parts['pass'])) {
            $base = (string) preg_replace('~//[^/]*@~', '//[redacted]@', $base, 1);
        }

        if (! isset($parts['query'])) {
            return $base;
        }

        parse_str($parts['query'], $query);
        try {
            $sanitizedQuery = http_build_query(MetadataSanitizer::sanitize($query, $sensitiveKeys));
        } catch (JsonException) {
            return '[redacted]';
        }

        return $sanitizedQuery === '' ? $base : $base . '?' . $sanitizedQuery;
    }

    /**
     * Returns only the path, and redacts the segment after a sensitive marker, such as `abc` in `/reset-token/abc`.
     *
     * A URL that cannot be parsed is redacted completely.
     *
     * @param list<string> $sensitiveKeys Markers, matched in any letter case as whole words of a segment.
     */
    public static function sanitizePath(string $url, array $sensitiveKeys = ['token', 'secret', 'password', 'key', 'signature']): string
    {
        $parts = parse_url($url);
        if ($parts === false) {
            return '[redacted]';
        }

        $path = $parts['path'] ?? '';

        // Keep this boundary safe even if a malformed parser result contains delimiters.
        $path = explode('?', $path, 2)[0];
        $path = explode('#', $path, 2)[0];
        $segments = explode('/', $path);

        foreach ($segments as $index => $segment) {
            if (! self::isSensitiveMarker($segment, $sensitiveKeys)) {
                continue;
            }

            $valueIndex = $index + 1;
            if (isset($segments[$valueIndex]) && $segments[$valueIndex] !== '') {
                $segments[$valueIndex] = '[redacted]';
            }
        }

        return implode('/', $segments);
    }

    /**
     * Matches a marker only as a whole word between `-`, `_`, `.` or the ends of the segment.
     *
     * @param list<string> $sensitiveKeys
     */
    private static function isSensitiveMarker(string $segment, array $sensitiveKeys): bool
    {
        $decodedSegment = rawurldecode($segment);

        foreach ($sensitiveKeys as $sensitiveKey) {
            $marker = trim($sensitiveKey);
            if ($marker === '') {
                continue;
            }

            $pattern = '/(?:^|[-_.])' . preg_quote($marker, '/') . '(?=$|[-_.])/i';
            if (preg_match($pattern, $decodedSegment) === 1) {
                return true;
            }
        }

        return false;
    }
}
