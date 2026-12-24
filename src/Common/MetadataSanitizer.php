<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Common;

use ReflectionReference;

/** Redacts metadata values by the name of their key. */
final class MetadataSanitizer
{
    /**
     * Replaces values with `[redacted]` when their array key contains a sensitive part, including keys of nested
     * arrays.
     *
     * The given array and the variables it refers to are not changed. An array that contains itself through a
     * reference is replaced with `[redacted]` where it repeats.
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
        return self::redact($metadata, $sensitiveKeys, []);
    }

    /**
     * @template TKey of array-key
     * @param array<TKey, mixed> $metadata
     * @param list<string> $sensitiveKeys
     * @param array<string, true> $openReferences References to the arrays that contain this one.
     * @return array<TKey, mixed>
     */
    private static function redact(array $metadata, array $sensitiveKeys, array $openReferences): array
    {
        $result = [];
        foreach ($metadata as $key => $value) {
            if (self::isSensitive((string) $key, $sensitiveKeys)) {
                $result[$key] = '[redacted]';
                continue;
            }
            if (!is_array($value)) {
                $result[$key] = $value;
                continue;
            }

            $reference = ReflectionReference::fromArrayElement($metadata, $key)?->getId();
            if ($reference === null) {
                $result[$key] = self::redact($value, $sensitiveKeys, $openReferences);
            } elseif (isset($openReferences[$reference])) {
                $result[$key] = '[redacted]';
            } else {
                $result[$key] = self::redact($value, $sensitiveKeys, [...$openReferences, $reference => true]);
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
