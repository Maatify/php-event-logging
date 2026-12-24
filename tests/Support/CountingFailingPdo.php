<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Support;

use PDO;
use PDOException;
use PDOStatement;

/** Counts the statements that are executed, and fails each of them. */
final class CountingFailingPdo extends PDO
{
    public int $executions = 0;

    public function __construct() {}

    /** @param array<int, mixed> $options */
    public function prepare(string $query, array $options = []): PDOStatement
    {
        return new class ($this) extends FakeStatement {
            public function __construct(private readonly CountingFailingPdo $pdo) {}

            /** @param array<string|int, mixed>|null $params */
            public function execute(?array $params = null): bool
            {
                $this->pdo->executions++;

                throw new PDOException('Connection lost');
            }
        };
    }
}
