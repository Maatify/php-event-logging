<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuditTrail\Repository\Mysql;

use DateTimeZone;
use Maatify\EventLogging\AuditTrail\Builder\AuditTrailAdminQueryDescriptorBuilder;
use Maatify\EventLogging\AuditTrail\Criteria\AuditTrailAdminQueryRequestDTO;
use Maatify\EventLogging\AuditTrail\DTO\AuditTrailSummaryDTO;
use Maatify\EventLogging\AuditTrail\Exception\AuditTrailAdminQueryInvalidArgumentException;
use Maatify\EventLogging\AuditTrail\Exception\AuditTrailStorageException;
use Maatify\EventLogging\AuditTrail\Repository\AuditTrailReportInterface;
use Maatify\EventLogging\Common\DTO\ActorCountDTO;
use Maatify\EventLogging\Common\DTO\ValueCountDTO;
use Maatify\EventLogging\Common\Enum\TrendIntervalEnum;
use Maatify\EventLogging\Common\Repository\Mysql\EventTables;
use Maatify\EventLogging\Common\Repository\Mysql\RowReader;
use Maatify\EventLogging\Common\Repository\Mysql\StatementExecutor;
use Maatify\EventLogging\Common\TrendPeriods;
use Maatify\EventLogging\Exception\RowHydrationException;
use PDO;
use PDOException;

/**
 * Counts the events of the MySQL table `maa_event_logging_audit_trail`, and of its archive table if the host wants it. It
 * never starts or ends a transaction.
 */
final class AuditTrailReportMysqlRepository implements AuditTrailReportInterface
{
    private const string COLUMNS = 'event_key, actor_type, actor_id, entity_type, occurred_at';
    private const int MAX_TOP = 100;

    private AuditTrailAdminQueryDescriptorBuilder $filters;
    private EventTables $tables;

    /** @param bool $includeArchive Whether to count the archive table as well, which must then exist. */
    public function __construct(private PDO $pdo, bool $includeArchive = false)
    {
        $this->tables = new EventTables('maa_event_logging_audit_trail', $includeArchive);
        $this->filters = new AuditTrailAdminQueryDescriptorBuilder();
    }

    public function summarize(AuditTrailAdminQueryRequestDTO $request, int $top = 10): AuditTrailSummaryDTO
    {
        if ($request->after === null || $request->before === null) {
            throw AuditTrailAdminQueryInvalidArgumentException::missingDateRange();
        }
        if ($top < 1 || $top > self::MAX_TOP) {
            throw AuditTrailAdminQueryInvalidArgumentException::invalidTop(self::MAX_TOP);
        }

        try {
            // COUNT(DISTINCT) skips a row with a null, and an ID is never empty text.
            $totals = new RowReader($this->rows(
                "COUNT(*) AS events, COUNT(DISTINCT actor_type, COALESCE(actor_id, '')) AS actors",
                $request,
            )[0] ?? []);

            return new AuditTrailSummaryDTO(
                events: $totals->requiredInt('events'),
                actors: $totals->requiredInt('actors'),
                topEventKeys: $this->topValues('event_key', $request, $top),
                topActors: array_map(
                    static function (array $row): ActorCountDTO {
                        $reader = new RowReader($row);

                        return new ActorCountDTO($reader->requiredString('actor_type'), $reader->nullableId('actor_id'), $reader->requiredInt('events'));
                    },
                    $this->topRows('actor_type, actor_id', $request, $top),
                ),
                topEntityTypes: $this->topValues('entity_type', $request, $top),
            );
        } catch (PDOException|RowHydrationException $e) {
            throw self::storageFailure($e);
        }
    }

    public function trend(AuditTrailAdminQueryRequestDTO $request, TrendIntervalEnum $interval, DateTimeZone $timeZone): array
    {
        if ($request->after === null || $request->before === null) {
            throw AuditTrailAdminQueryInvalidArgumentException::missingDateRange();
        }

        $periods = TrendPeriods::between($request->after, $request->before, $interval, $timeZone)
            ?? throw AuditTrailAdminQueryInvalidArgumentException::tooManyPeriods(TrendPeriods::MAX);

        try {
            return $periods->points($this->rows(
                $periods->numberSql('occurred_at') . ' AS period, COUNT(*) AS events',
                $request,
                ' GROUP BY period',
            ));
        } catch (PDOException|RowHydrationException $e) {
            throw self::storageFailure($e);
        }
    }

    /**
     * @return list<ValueCountDTO>
     *
     * @throws PDOException
     * @throws RowHydrationException
     */
    private function topValues(string $column, AuditTrailAdminQueryRequestDTO $request, int $top): array
    {
        return array_map(
            static function (array $row) use ($column): ValueCountDTO {
                $reader = new RowReader($row);

                return new ValueCountDTO($reader->requiredString($column), $reader->requiredInt('events'));
            },
            $this->topRows($column, $request, $top),
        );
    }

    /**
     * @param string $columns Trusted column names to group by.
     *
     * @return list<array<string, mixed>>
     *
     * @throws PDOException
     */
    private function topRows(string $columns, AuditTrailAdminQueryRequestDTO $request, int $top): array
    {
        return $this->rows("$columns, COUNT(*) AS events", $request, " GROUP BY $columns ORDER BY events DESC, $columns LIMIT $top");
    }

    /**
     * @param string $select Trusted SQL.
     * @param string $end Trusted SQL that follows the filters.
     *
     * @return list<array<string, mixed>>
     *
     * @throws PDOException
     */
    private function rows(string $select, AuditTrailAdminQueryRequestDTO $request, string $end = ''): array
    {
        $filtered = $this->filters->buildFilteredWhereAndParams($request);
        [$sql, $params] = $this->tables->aggregate($select, self::COLUMNS, $filtered['whereSql'], $filtered['params'], $end);

        return StatementExecutor::fetchAll(StatementExecutor::execute($this->pdo, $sql, $params));
    }

    private static function storageFailure(PDOException|RowHydrationException $e): AuditTrailStorageException
    {
        return new AuditTrailStorageException(
            message: ($e instanceof PDOException ? 'Failed to query audit trail: ' : 'Failed to map audit trail row: ') . $e->getMessage(),
            previous: $e,
        );
    }
}
