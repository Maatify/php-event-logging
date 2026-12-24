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
