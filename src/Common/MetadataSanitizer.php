<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Common;

use JsonException;

/** Redacts metadata values by the name of their key. */
final class MetadataSanitizer
{
    /** Nested levels that a MySQL JSON column accepts. */
    private const int MAX_DEPTH = 100;

    /** Limits the work when the same array occurs in many places. */
    private const int MAX_VALUES = 100_000;

    /**
     * Replaces values with `[redacted]` when their array key contains a sensitive part, including keys of nested
     * arrays.
     *
     * The given array and the variables it refers to are not changed. Other values are not inspected. Objects are
     * left unchanged, although JSON encoding can include their properties, so the host must not pass secrets.
     *
     * @template TKey of array-key
     * @param array<TKey, mixed> $metadata
     * @param list<string> $sensitiveKeys Parts of key names, matched in any letter case.
     * @return array<TKey, mixed>
     * @throws JsonException When the arrays have more than 100 nested levels, as an array that contains itself always
     *     has, or more than 100,000 values. The values of a redacted key do not count.
     */
    public static function sanitize(array $metadata, array $sensitiveKeys = ['password', 'token', 'secret', 'key', 'authorization', 'cookie']): array
    {
        $values = 0;

        return self::redact($metadata, $sensitiveKeys, 1, $values);
    }

    /**
     * @template TKey of array-key
     * @param array<TKey, mixed> $metadata
     * @param list<string> $sensitiveKeys
     * @param int $values Values that were copied so far, across all arrays.
     * @return array<TKey, mixed>
     * @throws JsonException When a limit is exceeded.
     */
    private static function redact(array $metadata, array $sensitiveKeys, int $depth, int &$values): array
    {
        if ($depth > self::MAX_DEPTH) {
            throw new JsonException('Metadata has more than 100 nested levels or contains itself');
        }

        $result = [];
        foreach ($metadata as $key => $value) {
            if (++$values > self::MAX_VALUES) {
                throw new JsonException('Metadata has more than 100,000 values');
            }
            if (self::isSensitive((string) $key, $sensitiveKeys)) {
                $result[$key] = '[redacted]';
            } elseif (is_array($value)) {
                $result[$key] = self::redact($value, $sensitiveKeys, $depth + 1, $values);
            } else {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    /** @param list<string> $sensitiveKeys */
    private static function isSensitive(string $key, array $sensitiveKeys): bool
    {
        foreach ($sensitiveKeys as $sensitiveKey) {
            if (stripos($key, $sensitiveKey) !== false) {
                return true;
            }
        }

        return false;
    }
}
