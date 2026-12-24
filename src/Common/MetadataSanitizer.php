<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Common;

/** Redacts metadata values by the name of their key. */
final class MetadataSanitizer
{
    /**
     * Replaces the value of every key that contains a sensitive part with `[redacted]`, at any depth.
     *
     * Values under other keys are not inspected, so a secret there stays.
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
