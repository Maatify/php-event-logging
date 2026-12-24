<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Common;

/** Redacts metadata values by the name of their key. */
final class MetadataSanitizer
{
    /**
     * Replaces values with `[redacted]` when their array key contains a sensitive part, including keys of nested
     * arrays.
     *
     * Other values are not inspected. Objects are left unchanged, although JSON encoding can include their
     * properties, so the host must not pass secrets.
     *
     * @template TKey of array-key
     * @param array<TKey, mixed> $metadata
     * @param list<string> $sensitiveKeys Parts of key names, matched in any letter case.
     * @return array<TKey, mixed>
     */
    public static function sanitize(array $metadata, array $sensitiveKeys = ['password', 'token', 'secret', 'key', 'authorization', 'cookie']): array
    {
        foreach ($metadata as $key => $value) {
            foreach ($sensitiveKeys as $sensitiveKey) {
                if (stripos((string) $key, $sensitiveKey) !== false) {
                    $metadata[$key] = '[redacted]';
                    continue 2;
                }
            }

            if (is_array($value)) {
                $metadata[$key] = self::sanitize($value, $sensitiveKeys);
            }
        }

        return $metadata;
    }
}
