<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Common;

/** Removes credentials and sensitive values from URLs before they are logged. */
final class UrlSanitizer
{
    private const array DEFAULT_PARTS = ['token', 'secret', 'password', 'key', 'signature'];

    /**
     * Redacts credentials and sensitive query values, including nested ones, and drops the fragment.
     *
     * Parameters end at `&` and at the characters of PHP's `arg_separator.input`. The other parameters keep their
     * names, order and repetitions. A URL that cannot be parsed is redacted completely, because its secrets cannot be
     * located.
     *
     * @param list<string>|null $sensitiveKeys Case-insensitive parts of the query keys to redact. Null uses `token`,
     *     `secret`, `password`, `key` and `signature`, and the names of one-time codes and session secrets.
     */
    public static function sanitize(string $url, ?array $sensitiveKeys = null): string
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

        // `parse_str()` would rename keys and drop repeated or numerous parameters.
        $separators = preg_quote('&' . ini_get('arg_separator.input'), '/');
        $parameters = [];
        foreach (preg_split("/[$separators]/", $parts['query'], -1, PREG_SPLIT_NO_EMPTY) ?: [] as $parameter) {
            [$key, $value] = array_map(urldecode(...), explode('=', $parameter, 2)) + [1 => ''];
            $parameters[] = urlencode($key) . '=' . urlencode(self::isSensitiveKey($key, $sensitiveKeys) ? '[redacted]' : $value);
        }

        return $parameters === [] ? $base : $base . '?' . implode('&', $parameters);
    }

    /**
     * Returns only the path, and redacts the segment after a sensitive marker, such as `abc` in `/reset-token/abc`.
     *
     * A URL that cannot be parsed is redacted completely.
     *
     * @param list<string>|null $sensitiveKeys Markers, matched in any letter case as whole words of a segment. Null uses
     *     the same defaults as {@see self::sanitize()}.
     */
    public static function sanitizePath(string $url, ?array $sensitiveKeys = null): string
    {
        $parts = parse_url($url);
        if ($parts === false) {
            return '[redacted]';
        }

        $segments = explode('/', $parts['path'] ?? '');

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
     * Matches the key as it is written, and with `_` in place of every dot, space and `[`, which PHP can turn into it.
     *
     * @param list<string>|null $sensitiveKeys
     */
    private static function isSensitiveKey(string $key, ?array $sensitiveKeys): bool
    {
        foreach ($sensitiveKeys ?? self::DEFAULT_PARTS as $sensitiveKey) {
            if (stripos($key, $sensitiveKey) !== false || stripos(strtr($key, '. [', '___'), $sensitiveKey) !== false) {
                return true;
            }
        }

        // In `user[otp][value]`, each part between the brackets is a name.
        return $sensitiveKeys === null && array_any(explode('[', str_replace(']', '', $key)), SecretKeyName::matches(...));
    }

    /**
     * Matches a marker only as a whole word between `-`, `_`, `.` or the ends of the segment.
     *
     * @param list<string>|null $sensitiveKeys
     */
    private static function isSensitiveMarker(string $segment, ?array $sensitiveKeys): bool
    {
        $decodedSegment = rawurldecode($segment);

        foreach ($sensitiveKeys ?? self::DEFAULT_PARTS as $sensitiveKey) {
            $marker = trim($sensitiveKey);
            if ($marker === '') {
                continue;
            }

            $pattern = '/(?:^|[-_.])' . preg_quote($marker, '/') . '(?=$|[-_.])/i';
            if (preg_match($pattern, $decodedSegment) === 1) {
                return true;
            }
        }

        return $sensitiveKeys === null && SecretKeyName::matches($decodedSegment);
    }
}
