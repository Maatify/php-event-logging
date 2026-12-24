<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Support;

use JsonSerializable;
use RuntimeException;

/** Metadata of a host that can be encoded only once, like one that reads a generator. */
final class SingleUseMetadata implements JsonSerializable
{
    private bool $used = false;

    public function __construct(private readonly mixed $value) {}

    public function jsonSerialize(): mixed
    {
        if ($this->used) {
            throw new RuntimeException('Already encoded');
        }
        $this->used = true;

        return $this->value;
    }
}
