<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Common;

use JsonException;
use Throwable;

/**
 * Encodes metadata that the host supplied.
 *
 * @internal
 */
final class MetadataEncoder
{
    /** Nested levels that a MySQL JSON column accepts. */
    private const int MAX_DEPTH = 100;

    /**
     * Replaces every object with the plain values that it encodes to. An object can give a different result, or fail,
     * when it is encoded again, so the values that are checked and the values that are stored must be the same.
     *
     * JSON objects become `stdClass`, which keeps an empty object and numeric names apart from a list. They become
     * arrays when a name starts with a NUL byte, because a PHP object cannot hold it.
     *
     * @template TKey of array-key
     * @param array<TKey, mixed> $metadata
     * @return array<TKey, mixed>
     * @throws JsonException When an object cannot be encoded.
     */
    public static function plain(array $metadata): array
    {
        $result = [];
        foreach ($metadata as $key => $value) {
            if (is_array($value)) {
                $result[$key] = self::plain($value);
            } elseif (is_object($value)) {
                $json = self::encode([$value]);
                try {
                    $decoded = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
                } catch (JsonException) {
                    $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
                }
                $result[$key] = is_array($decoded) ? $decoded[0] : null;
            } else {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    /**
     * An object in the metadata can throw anything from its `jsonSerialize()` method, so every failure becomes a
     * `JsonException` that keeps the original message and exception.
     *
     * @param array<mixed> $metadata
     * @throws JsonException When the metadata cannot be encoded or has more than 100 nested levels.
     */
    public static function encode(array $metadata): string
    {
        try {
            return self::json($metadata);
        } catch (JsonException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new JsonException($e->getMessage(), 0, $e);
        }
    }

    /**
     * @param array<mixed> $metadata
     * @throws Throwable Whatever an object in the metadata throws, or a `JsonException` of PHP itself.
     */
    private static function json(array $metadata): string
    {
        return json_encode($metadata, JSON_THROW_ON_ERROR, self::MAX_DEPTH);
    }
}
