<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Common\Repository\Mysql;

/**
 * Builds the reads of one event table, alone or together with its archive table.
 *
 * All arguments are trusted SQL. Conditions contain values only as named parameters, which must differ for each table,
 * because a native prepared statement cannot use a name twice.
 *
 * @internal
 */
final readonly class EventTables
{
    public const string ARCHIVE_SUFFIX = '_archive';
    public const int DEFAULT_PER_PAGE = 20;
    public const int MAX_PER_PAGE = 200;

    public function __construct(private string $table, private bool $includeArchive) {}

    /**
     * Selects rows. With an archive, `$end` applies to each table first, so that the server merges only rows that the
     * result can contain.
     *
     * @param string $where Empty, or conditions that start with ` WHERE `.
     * @param array<string, int|string> $params
     * @param string $end Order and limit, which must start with a space and name selected columns.
     *
     * @return array{string, array<string, int|string>}
     */
    public function select(string $columns, string $where, array $params, string $end = ''): array
    {
        $sql = "SELECT $columns FROM {$this->table}$where$end";
        if (! $this->includeArchive) {
            return [$sql, $params];
        }

        return [
            "($sql) UNION ALL (SELECT $columns FROM " . $this->table . self::ARCHIVE_SUFFIX . self::renamed($where) . "$end)$end",
            self::forBoth($params),
        ];
    }

    /**
     * Counts rows.
     *
     * @param string $where Empty, or conditions that start with ` WHERE `.
     * @param array<string, int|string> $params
     *
     * @return array{string, array<string, int|string>}
     */
    public function count(string $where, array $params): array
    {
        $sql = "SELECT COUNT(*) FROM {$this->table}$where";
        if (! $this->includeArchive) {
            return [$sql, $params];
        }

        return [
            "SELECT ($sql) + (SELECT COUNT(*) FROM " . $this->table . self::ARCHIVE_SUFFIX . self::renamed($where) . ')',
            self::forBoth($params),
        ];
    }

    /**
     * Calculates totals or groups over all rows.
     *
     * @param string $select The result.
     * @param string $columns Every column that `$select` and `$end` use.
     * @param string $where Empty, or conditions that start with ` WHERE `.
     * @param array<string, int|string> $params
     * @param string $end Grouping, order and limit, which must start with a space.
     *
     * @return array{string, array<string, int|string>}
     */
    public function aggregate(string $select, string $columns, string $where, array $params, string $end = ''): array
    {
        if (! $this->includeArchive) {
            return ["SELECT $select FROM {$this->table}$where$end", $params];
        }

        [$rows, $params] = $this->select($columns, $where, $params);

        return ["SELECT $select FROM ($rows) AS all_events$end", $params];
    }

    /**
     * Selects the rows that a page of the pagination library needs. The library adds its own order, limit and offset.
     *
     * With an archive, the rows taken from each table are limited. The limit is always high enough for the page. It can be
     * higher than necessary, because a page size below the default counts as the default here, and because the library
     * replaces a page that is too high.
     *
     * @param string $where Empty, or conditions that start with ` WHERE `.
     * @param array<string, int|string> $params
     * @param string|null $direction Direction from the request object, which replaces an invalid one by itself.
     *
     * @return array{string, array<string, int|string>}
     */
    public function page(string $columns, string $where, array $params, int|string|null $page, int|string|null $perPage, ?string $direction): array
    {
        if (! $this->includeArchive) {
            return $this->select($columns, $where, $params);
        }

        $rows = min(self::MAX_PER_PAGE, max(self::DEFAULT_PER_PAGE, (int) trim((string) $perPage)));
        $last = $rows * min(intdiv(PHP_INT_MAX, $rows), max(1, (int) trim((string) $page)));
        $order = $direction === 'ASC' ? 'ASC' : 'DESC';
        [$sql, $params] = $this->select($columns, $where, $params, " ORDER BY occurred_at $order, id DESC LIMIT $last");

        return ["SELECT $columns FROM ($sql) AS all_events", $params];
    }

    private static function renamed(string $where): string
    {
        return (string) preg_replace('/:\w+/', '$0' . self::ARCHIVE_SUFFIX, $where);
    }

    /**
     * @param array<string, int|string> $params
     *
     * @return array<string, int|string>
     */
    private static function forBoth(array $params): array
    {
        foreach ($params as $name => $value) {
            $params[$name . self::ARCHIVE_SUFFIX] = $value;
        }

        return $params;
    }
}
