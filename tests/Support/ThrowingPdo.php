<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Support;

use PDO;
use PDOException;
use PDOStatement;

/** Connection that fails when a statement is prepared. */
class ThrowingPdo extends PDO
{
    public function __construct() {}

    /** @param array<int, mixed> $options */
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        throw new PDOException('Simulated PDO connection/prepare error');
    }
}
