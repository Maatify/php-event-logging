<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Common\Repository\Mysql;

use Maatify\EventLogging\Exception\RowHydrationException;
use PDO;
use PDOException;
use Throwable;

/**
 * Runs the transactions of the jobs that the host starts, and reports failure the same way under every PDO error mode.
 *
 * @internal
 */
final class OwnTransaction
{
    /**
     * Tells whether the connection is in autocommit mode without an open transaction.
     *
     * The server is asked, because PDO does not notice a `SET autocommit` statement. Such a query opens no transaction.
     *
     * @throws PDOException|RowHydrationException
     */
    public static function isPossible(PDO $pdo): bool
    {
        if ($pdo->inTransaction()) {
            return false;
        }
        $rows = StatementExecutor::fetchAll(StatementExecutor::execute($pdo, 'SELECT @@autocommit AS autocommit', []));

        return (new RowReader($rows[0] ?? []))->requiredInt('autocommit') === 1;
    }

    /**
     * @template T
     * @param callable(): T $work
     * @return T
     * @throws PDOException Also when PDO only returns false.
     */
    public static function run(PDO $pdo, callable $work): mixed
    {
        if (! $pdo->beginTransaction()) {
            throw new PDOException('The transaction could not be started.');
        }

        try {
            $result = $work();
            if (! $pdo->commit()) {
                throw new PDOException('The transaction could not be committed.');
            }
        } catch (Throwable $failure) {
            try {
                $pdo->rollBack();
            } catch (PDOException) {
                // The first failure is the one to report. A lost connection or a failed commit leaves no transaction.
            }

            throw $failure;
        }

        return $result;
    }
}
