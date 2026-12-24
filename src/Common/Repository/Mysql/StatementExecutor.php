<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Common\Repository\Mysql;

use PDO;
use PDOException;
use PDOStatement;

/**
 * Runs a prepared statement, fetches its rows, and reports failure the same way under every PDO error mode.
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

    /**
     * @return list<array<string, mixed>>
     *
     * @throws PDOException When fetching fails, including when PDO only returns the rows it already had.
     */
    public static function fetchAll(PDOStatement $statement): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        self::assertFetched($statement);

        return $rows;
    }

    /**
     * Fetches one row, or null once the result is complete.
     *
     * @return array<string, mixed>|null
     *
     * @throws PDOException When fetching fails, including when PDO only returns false.
     */
    public static function fetchNext(PDOStatement $statement): ?array
    {
        /** @var array<string, mixed>|false $row */
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if ($row !== false) {
            return $row;
        }

        self::assertFetched($statement);

        return null;
    }

    /** PDO reports both the end of a result and a failed fetch as false; only the SQLSTATE tells them apart. */
    private static function assertFetched(PDOStatement $statement): void
    {
        if ($statement->errorCode() !== PDO::ERR_NONE) {
            throw self::failure('fetch', $statement->errorInfo());
        }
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
