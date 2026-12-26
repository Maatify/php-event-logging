<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DiagnosticsTelemetry\Repository\Mysql;

use DateTimeZone;
use Maatify\EventLogging\DiagnosticsTelemetry\Builder\DiagnosticsTelemetryAdminQueryDescriptorBuilder;
use Maatify\EventLogging\DiagnosticsTelemetry\Criteria\DiagnosticsTelemetryAdminQueryRequestDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\DTO\DiagnosticsTelemetryEventKeyCountDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\DTO\DiagnosticsTelemetrySummaryDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\Exception\DiagnosticsTelemetryAdminQueryInvalidArgumentException;
use Maatify\EventLogging\DiagnosticsTelemetry\Exception\DiagnosticsTelemetryStorageException;
use Maatify\EventLogging\DiagnosticsTelemetry\Repository\DiagnosticsTelemetryReportInterface;
use Maatify\EventLogging\Common\DTO\ValueCountDTO;
use Maatify\EventLogging\Common\Enum\TrendIntervalEnum;
use Maatify\EventLogging\Common\Repository\Mysql\RowReader;
use Maatify\EventLogging\Common\Repository\Mysql\StatementExecutor;
use Maatify\EventLogging\Common\TrendPeriods;
use Maatify\EventLogging\Exception\RowHydrationException;
use PDO;
use PDOException;

/** Counts the events of the MySQL table `maa_event_logging_diagnostics_telemetry`. It never starts or ends a transaction. */
final class DiagnosticsTelemetryReportMysqlRepository implements DiagnosticsTelemetryReportInterface
{
    private const string TABLE = 'maa_event_logging_diagnostics_telemetry';
    private const int MAX_TOP = 100;

    private DiagnosticsTelemetryAdminQueryDescriptorBuilder $filters;

    public function __construct(private PDO $pdo)
    {
        $this->filters = new DiagnosticsTelemetryAdminQueryDescriptorBuilder();
    }

    public function summarize(DiagnosticsTelemetryAdminQueryRequestDTO $request, int $top = 10): DiagnosticsTelemetrySummaryDTO
    {
        if ($request->after === null || $request->before === null) {
            throw DiagnosticsTelemetryAdminQueryInvalidArgumentException::missingDateRange();
        }
        if ($top < 1 || $top > self::MAX_TOP) {
            throw DiagnosticsTelemetryAdminQueryInvalidArgumentException::invalidTop(self::MAX_TOP);
        }

        try {
            // COUNT(DISTINCT) skips a row with a null, and an ID is never empty text.
            $totals = new RowReader($this->rows(
                "COUNT(*) AS events, COUNT(DISTINCT actor_type, COALESCE(actor_id, '')) AS actors",
                $request,
            )[0] ?? []);

            return new DiagnosticsTelemetrySummaryDTO(
                events: $totals->requiredInt('events'),
                actors: $totals->requiredInt('actors'),
                topEventKeys: array_map(
                    static function (array $row): DiagnosticsTelemetryEventKeyCountDTO {
                        $reader = new RowReader($row);

                        return new DiagnosticsTelemetryEventKeyCountDTO(
                            value: $reader->requiredString('event_key'),
                            events: $reader->requiredInt('events'),
                            averageDurationMs: $reader->nullableInt('average_duration_ms'),
                            longestDurationMs: $reader->nullableInt('longest_duration_ms'),
                        );
                    },
                    // SUM, COUNT and MAX skip a null. Integers round exactly, but AVG() depends on a setting of the server.
                    $this->topRows('event_key', $request, $top, ', (2 * SUM(duration_ms) + COUNT(duration_ms)) DIV (2 * COUNT(duration_ms)) AS average_duration_ms, MAX(duration_ms) AS longest_duration_ms'),
                ),
                topSeverities: $this->topValues('severity', $request, $top),
                topRouteNames: $this->topValues('route_name', $request, $top),
            );
        } catch (PDOException|RowHydrationException $e) {
            throw self::storageFailure($e);
        }
    }

    public function trend(DiagnosticsTelemetryAdminQueryRequestDTO $request, TrendIntervalEnum $interval, DateTimeZone $timeZone): array
    {
        if ($request->after === null || $request->before === null) {
            throw DiagnosticsTelemetryAdminQueryInvalidArgumentException::missingDateRange();
        }

        $periods = TrendPeriods::between($request->after, $request->before, $interval, $timeZone)
            ?? throw DiagnosticsTelemetryAdminQueryInvalidArgumentException::tooManyPeriods(TrendPeriods::MAX);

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
    private function topValues(string $column, DiagnosticsTelemetryAdminQueryRequestDTO $request, int $top): array
    {
        return array_map(
            static function (array $row) use ($column): ValueCountDTO {
                $reader = new RowReader($row);
                // Only the route name is optional.
                $value = $column === 'route_name' ? $reader->nullableString($column) : $reader->requiredString($column);

                return new ValueCountDTO($value, $reader->requiredInt('events'));
            },
            $this->topRows($column, $request, $top),
        );
    }

    /**
     * @param string $column Trusted column name to group by.
     * @param string $more Trusted SQL of further selected values.
     *
     * @return list<array<string, mixed>>
     *
     * @throws PDOException
     */
    private function topRows(string $column, DiagnosticsTelemetryAdminQueryRequestDTO $request, int $top, string $more = ''): array
    {
        return $this->rows("$column, COUNT(*) AS events$more", $request, " GROUP BY $column ORDER BY events DESC, $column LIMIT $top");
    }

    /**
     * @param string $select Trusted SQL.
     * @param string $end Trusted SQL that follows the filters.
     *
     * @return list<array<string, mixed>>
     *
     * @throws PDOException
     */
    private function rows(string $select, DiagnosticsTelemetryAdminQueryRequestDTO $request, string $end = ''): array
    {
        $filtered = $this->filters->buildFilteredWhereAndParams($request);

        return StatementExecutor::fetchAll(StatementExecutor::execute(
            $this->pdo,
            "SELECT $select FROM " . self::TABLE . $filtered['whereSql'] . $end,
            $filtered['params'],
        ));
    }

    private static function storageFailure(PDOException|RowHydrationException $e): DiagnosticsTelemetryStorageException
    {
        return new DiagnosticsTelemetryStorageException(
            message: ($e instanceof PDOException ? 'Failed to query DiagnosticsTelemetry records: ' : 'Failed to map DiagnosticsTelemetry row: ') . $e->getMessage(),
            previous: $e,
        );
    }
}
