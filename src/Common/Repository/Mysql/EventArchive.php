<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Common\Repository\Mysql;

use DateTimeImmutable;
use Maatify\EventLogging\Common\DateTimeFormat;
use Maatify\EventLogging\Common\DTO\RetentionRunResultDTO;
use Maatify\EventLogging\Exception\RowHydrationException;
use PDO;
use PDOException;

/**
 * Moves old rows of one event table to its archive table, and deletes old rows of either.
 *
 * Every batch has its own transaction, so a failure leaves each event in exactly one table. Several runs can work at the
 * same time, because each one skips the rows that another holds.
 *
 * @internal
 */
final readonly class EventArchive
{
    private const int BATCH = 1000;

    /** @param string $table Trusted name of the event table. */
    public function __construct(private PDO $pdo, private string $table) {}

    /** @throws PDOException|RowHydrationException */
    public function move(DateTimeImmutable $before, int $limit): RetentionRunResultDTO
    {
        return $this->run($this->table, $before, $limit, $this->table . EventTables::ARCHIVE_SUFFIX);
    }

    /** @throws PDOException|RowHydrationException */
    public function delete(DateTimeImmutable $before, int $limit): RetentionRunResultDTO
    {
        return $this->run($this->table, $before, $limit);
    }

    /** @throws PDOException|RowHydrationException */
    public function deleteArchived(DateTimeImmutable $before, int $limit): RetentionRunResultDTO
    {
        return $this->run($this->table . EventTables::ARCHIVE_SUFFIX, $before, $limit);
    }

    /**
     * @param string|null $target Table that keeps the rows, or null to delete them.
     *
     * @throws PDOException|RowHydrationException
     */
    private function run(string $source, DateTimeImmutable $before, int $limit, ?string $target = null): RetentionRunResultDTO
    {
        if (! OwnTransaction::isPossible($this->pdo)) {
            throw new PDOException('Moving or deleting old events needs a connection in autocommit mode without an open transaction.');
        }

        $columns = $target === null ? '' : $this->sharedColumns($source, $target);
        $params = [':before' => DateTimeFormat::toUtcStorage($before)];
        $limit = max(1, $limit);
        $events = 0;

        do {
            // The default level of MySQL would also lock the gaps between the rows, and a recorder could wait for them.
            // This applies only to the next transaction.
            StatementExecutor::execute($this->pdo, 'SET TRANSACTION ISOLATION LEVEL READ COMMITTED', []);
            $size = min(self::BATCH, $limit - $events);
            $count = OwnTransaction::run($this->pdo, fn(): int => $this->batch($source, $params, $size, $target, $columns));
            $events += $count;
        } while ($count > 0 && $events < $limit);

        return new RetentionRunResultDTO($events, $this->rows("SELECT 1 FROM $source WHERE occurred_at < :before LIMIT 1", $params) !== []);
    }

    /**
     * @param array<string, string> $params
     *
     * @throws PDOException|RowHydrationException
     */
    private function batch(string $source, array $params, int $size, ?string $target, string $columns): int
    {
        // A skip scan of another index, which MySQL likes when that index has few values, would lock every old row to sort
        // them. In the order of the time index, only the chosen rows are locked.
        $ids = array_map(
            static fn(array $row): int => (new RowReader($row))->requiredInt('id'),
            $this->rows("SELECT /*+ NO_SKIP_SCAN($source) */ id FROM $source WHERE occurred_at < :before ORDER BY occurred_at, id LIMIT $size FOR UPDATE SKIP LOCKED", $params),
        );
        if ($ids === []) {
            return 0;
        }

        $list = implode(', ', $ids);
        if ($target !== null) {
            StatementExecutor::execute($this->pdo, "INSERT INTO $target ($columns) SELECT $columns FROM $source WHERE id IN ($list)", []);
        }

        // With `WHERE id IN (...)`, MySQL can scan the table instead of using the primary key, even with FORCE INDEX.
        // It would then wait for rows that others hold, and two runs could block each other. A join looks up each ID.
        return StatementExecutor::execute(
            $this->pdo,
            "DELETE event FROM JSON_TABLE('[$list]', '$[*]' COLUMNS (id BIGINT UNSIGNED PATH '$')) AS chosen"
            . " STRAIGHT_JOIN $source AS event ON event.id = chosen.id",
            [],
        )->rowCount();
    }

    /**
     * Without strict mode, MySQL would change a value that the archive cannot hold, and a column that the archive does not
     * have would be lost with the original row.
     *
     * @return string The columns of both tables.
     *
     * @throws PDOException|RowHydrationException
     */
    private function sharedColumns(string $source, string $target): string
    {
        $columns = [$source => [], $target => []];
        $rows = $this->rows(
            'SELECT TABLE_NAME AS table_name, COLUMN_NAME AS column_name, CONCAT_WS(\' \', COLUMN_TYPE, COLLATION_NAME, IS_NULLABLE) AS definition'
            . ' FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (:source, :target) ORDER BY COLUMN_NAME',
            [':source' => $source, ':target' => $target],
        );
        foreach ($rows as $row) {
            $reader = new RowReader($row);
            $columns[$reader->requiredString('table_name')][$reader->requiredString('column_name')] = $reader->requiredString('definition');
        }
        if ($columns[$source] === [] || $columns[$source] !== $columns[$target]) {
            throw new PDOException("The columns of $target must exist and be the same as those of $source.");
        }

        return implode(', ', array_map(static fn(string $name): string => '`' . str_replace('`', '``', $name) . '`', array_keys($columns[$source])));
    }

    /**
     * @param array<string, string> $params
     *
     * @return list<array<string, mixed>>
     *
     * @throws PDOException
     */
    private function rows(string $sql, array $params): array
    {
        return StatementExecutor::fetchAll(StatementExecutor::execute($this->pdo, $sql, $params));
    }
}
