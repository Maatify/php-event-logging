<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\ConsumerVerificationHarness;

use LogicException;

/** The host's container: the package definitions only need get() and has(). */
final class HarnessContainer
{
    /** @var array<string, object> */
    private array $instances = [];

    /** @param array<string, callable(mixed): object> $definitions */
    public function __construct(private readonly array $definitions) {}

    /**
     * @template T of object
     * @param class-string<T> $id
     * @return T
     */
    public function get(string $id): object
    {
        $service = $this->instances[$id] ??= ($this->definitions[$id] ?? throw new LogicException("No definition for {$id}"))($this);
        if (! $service instanceof $id) {
            throw new LogicException("The definition of {$id} returned another type.");
        }

        return $service;
    }

    public function has(string $id): bool
    {
        return isset($this->definitions[$id]);
    }
}
