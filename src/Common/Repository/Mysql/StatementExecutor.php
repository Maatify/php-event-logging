<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Common\Repository\Mysql;

use PDO;
use PDOException;
use PDOStatement;

/**
 * Runs a prepared statement and reports failure the same way under every PDO error mode.
 *
 * @internal
 */
final class StatementExecutor
{
    /**
     * @param array<string, int|string|null> $parameters
     *
     * @throws PDOException When preparation or execution fails, including when PDO only returns false.
     */
    public static function execute(PDO $pdo, string $sql, array $parameters): PDOStatement
    {
        $statement = $pdo->prepare($sql);
        if ($statement === false) {
            throw self::failure('prepare', $pdo->errorInfo());
        }

        if (! $statement->execute($parameters)) {
            throw self::failure('execute', $statement->errorInfo());
        }

        return $statement;
    }

    /** @param array<mixed> $errorInfo */
    private static function failure(string $stage, array $errorInfo): PDOException
    {
        $state = is_string($errorInfo[0] ?? null) ? $errorInfo[0] : 'HY000';
        $detail = is_string($errorInfo[2] ?? null) ? $errorInfo[2] : 'no driver message';

        $exception = new PDOException(sprintf('Statement %s failed: SQLSTATE[%s] %s', $stage, $state, $detail));
        $exception->errorInfo = $errorInfo;

        return $exception;
    }
}
