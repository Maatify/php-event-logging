<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuthoritativeAudit\Repository\Mysql;

use DateTimeZone;
use Maatify\EventLogging\AuthoritativeAudit\Builder\AuthoritativeAuditAdminQueryDescriptorBuilder;
use Maatify\EventLogging\AuthoritativeAudit\Criteria\AuthoritativeAuditAdminQueryRequestDTO;
use Maatify\EventLogging\AuthoritativeAudit\DTO\AuthoritativeAuditSummaryDTO;
use Maatify\EventLogging\AuthoritativeAudit\Exception\AuthoritativeAuditAdminQueryInvalidArgumentException;
use Maatify\EventLogging\AuthoritativeAudit\Exception\AuthoritativeAuditStorageException;
use Maatify\EventLogging\AuthoritativeAudit\Repository\AuthoritativeAuditReportInterface;
use Maatify\EventLogging\Common\DTO\ActorCountDTO;
use Maatify\EventLogging\Common\DTO\ValueCountDTO;
use Maatify\EventLogging\Common\Enum\TrendIntervalEnum;
use Maatify\EventLogging\Common\Repository\Mysql\RowReader;
use Maatify\EventLogging\Common\Repository\Mysql\StatementExecutor;
use Maatify\EventLogging\Common\TrendPeriods;
use Maatify\EventLogging\Exception\RowHydrationException;
use PDO;
use PDOException;

/** Counts the events of the MySQL table `maa_event_logging_authoritative_audit_log`. It never starts or ends a transaction. */
final class AuthoritativeAuditReportMysqlRepository implements AuthoritativeAuditReportInterface
{
    private const string TABLE = 'maa_event_logging_authoritative_audit_log';
    private const int MAX_TOP = 100;

    private AuthoritativeAuditAdminQueryDescriptorBuilder $filters;

    public function __construct(private PDO $pdo)
    {
        $this->filters = new AuthoritativeAuditAdminQueryDescriptorBuilder();
    }

    public function summarize(AuthoritativeAuditAdminQueryRequestDTO $request, int $top = 10): AuthoritativeAuditSummaryDTO
    {
        if ($request->after === null || $request->before === null) {
            throw AuthoritativeAuditAdminQueryInvalidArgumentException::missingDateRange();
        }
        if ($top < 1 || $top > self::MAX_TOP) {
            throw AuthoritativeAuditAdminQueryInvalidArgumentException::invalidTop(self::MAX_TOP);
        }

        try {
            // COUNT(DISTINCT) skips a row with a null, and an ID is never empty text.
            $totals = new RowReader($this->rows(
                "COUNT(*) AS events, COUNT(DISTINCT actor_type, COALESCE(actor_id, '')) AS actors",
                $request,
            )[0] ?? []);

            return new AuthoritativeAuditSummaryDTO(
                events: $totals->requiredInt('events'),
                actors: $totals->requiredInt('actors'),
                topActions: $this->topValues('action', $request, $top),
                topRiskLevels: $this->topValues('risk_level', $request, $top),
                topActors: array_map(
                    static function (array $row): ActorCountDTO {
                        $reader = new RowReader($row);

                        return new ActorCountDTO($reader->requiredString('actor_type'), $reader->nullableId('actor_id'), $reader->requiredInt('events'));
                    },
                    $this->topRows('actor_type, actor_id', $request, $top),
                ),
                topTargetTypes: $this->topValues('target_type', $request, $top),
            );
        } catch (PDOException|RowHydrationException $e) {
            throw self::storageFailure($e);
        }
    }

    public function trend(AuthoritativeAuditAdminQueryRequestDTO $request, TrendIntervalEnum $interval, DateTimeZone $timeZone): array
    {
        if ($request->after === null || $request->before === null) {
            throw AuthoritativeAuditAdminQueryInvalidArgumentException::missingDateRange();
        }

        $periods = TrendPeriods::between($request->after, $request->before, $interval, $timeZone)
            ?? throw AuthoritativeAuditAdminQueryInvalidArgumentException::tooManyPeriods(TrendPeriods::MAX);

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
    private function topValues(string $column, AuthoritativeAuditAdminQueryRequestDTO $request, int $top): array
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
    private function topRows(string $columns, AuthoritativeAuditAdminQueryRequestDTO $request, int $top): array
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
    private function rows(string $select, AuthoritativeAuditAdminQueryRequestDTO $request, string $end = ''): array
    {
        $filtered = $this->filters->buildFilteredWhereAndParams($request);

        return StatementExecutor::fetchAll(StatementExecutor::execute(
            $this->pdo,
            "SELECT $select FROM " . self::TABLE . $filtered['whereSql'] . $end,
            $filtered['params'],
        ));
    }

    private static function storageFailure(PDOException|RowHydrationException $e): AuthoritativeAuditStorageException
    {
        return new AuthoritativeAuditStorageException(
            message: ($e instanceof PDOException ? 'Failed to query AuthoritativeAudit records: ' : 'Failed to map AuthoritativeAudit row: ') . $e->getMessage(),
            previous: $e,
        );
    }
}
