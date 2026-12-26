<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DeliveryOperations\Repository\Mysql;

use DateTimeZone;
use Maatify\EventLogging\DeliveryOperations\Builder\DeliveryOperationsAdminQueryDescriptorBuilder;
use Maatify\EventLogging\DeliveryOperations\Criteria\DeliveryOperationsAdminQueryRequestDTO;
use Maatify\EventLogging\DeliveryOperations\DTO\DeliveryOperationsChannelStatusCountDTO;
use Maatify\EventLogging\DeliveryOperations\DTO\DeliveryOperationsProviderStatusCountDTO;
use Maatify\EventLogging\DeliveryOperations\DTO\DeliveryOperationsSummaryDTO;
use Maatify\EventLogging\DeliveryOperations\Exception\DeliveryOperationsAdminQueryInvalidArgumentException;
use Maatify\EventLogging\DeliveryOperations\Exception\DeliveryOperationsStorageException;
use Maatify\EventLogging\DeliveryOperations\Repository\DeliveryOperationsReportInterface;
use Maatify\EventLogging\Common\DTO\ValueCountDTO;
use Maatify\EventLogging\Common\Enum\TrendIntervalEnum;
use Maatify\EventLogging\Common\Repository\Mysql\RowReader;
use Maatify\EventLogging\Common\Repository\Mysql\StatementExecutor;
use Maatify\EventLogging\Common\TrendPeriods;
use Maatify\EventLogging\Exception\RowHydrationException;
use PDO;
use PDOException;

/** Counts the events of the MySQL table `maa_event_logging_delivery_operations`. It never starts or ends a transaction. */
final class DeliveryOperationsReportMysqlRepository implements DeliveryOperationsReportInterface
{
    private const string TABLE = 'maa_event_logging_delivery_operations';
    private const int MAX_TOP = 100;

    private DeliveryOperationsAdminQueryDescriptorBuilder $filters;

    public function __construct(private PDO $pdo)
    {
        $this->filters = new DeliveryOperationsAdminQueryDescriptorBuilder();
    }

    public function summarize(DeliveryOperationsAdminQueryRequestDTO $request, int $top = 10): DeliveryOperationsSummaryDTO
    {
        if ($request->after === null || $request->before === null) {
            throw DeliveryOperationsAdminQueryInvalidArgumentException::missingDateRange();
        }
        if ($top < 1 || $top > self::MAX_TOP) {
            throw DeliveryOperationsAdminQueryInvalidArgumentException::invalidTop(self::MAX_TOP);
        }

        try {
            // COUNT(DISTINCT) skips a row with a null, so an event without a type and ID has no actor. The first value also
            // keeps an event without a type apart from one whose type is blank, which the collation treats as empty text.
            // An ID is never blank.
            $totals = new RowReader($this->rows(
                "COUNT(*) AS events, COUNT(DISTINCT IF(actor_type IS NULL AND actor_id IS NULL, NULL, actor_type IS NULL), COALESCE(actor_type, ''), COALESCE(actor_id, '')) AS actors",
                $request,
            )[0] ?? []);

            return new DeliveryOperationsSummaryDTO(
                events: $totals->requiredInt('events'),
                actors: $totals->requiredInt('actors'),
                topStatuses: $this->topValues('status', $request, $top),
                topChannelStatuses: array_map(
                    static function (array $row): DeliveryOperationsChannelStatusCountDTO {
                        $reader = new RowReader($row);

                        return new DeliveryOperationsChannelStatusCountDTO($reader->requiredString('channel'), $reader->requiredString('status'), $reader->requiredInt('events'));
                    },
                    $this->topRows('channel, status', $request, $top),
                ),
                topProviderStatuses: array_map(
                    static function (array $row): DeliveryOperationsProviderStatusCountDTO {
                        $reader = new RowReader($row);

                        return new DeliveryOperationsProviderStatusCountDTO($reader->nullableString('provider'), $reader->requiredString('status'), $reader->requiredInt('events'));
                    },
                    $this->topRows('provider, status', $request, $top),
                ),
                topErrorCodes: $this->topValues('error_code', $request, $top),
            );
        } catch (PDOException|RowHydrationException $e) {
            throw self::storageFailure($e);
        }
    }

    public function trend(DeliveryOperationsAdminQueryRequestDTO $request, TrendIntervalEnum $interval, DateTimeZone $timeZone): array
    {
        if ($request->after === null || $request->before === null) {
            throw DeliveryOperationsAdminQueryInvalidArgumentException::missingDateRange();
        }

        $periods = TrendPeriods::between($request->after, $request->before, $interval, $timeZone)
            ?? throw DeliveryOperationsAdminQueryInvalidArgumentException::tooManyPeriods(TrendPeriods::MAX);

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
    private function topValues(string $column, DeliveryOperationsAdminQueryRequestDTO $request, int $top): array
    {
        return array_map(
            static function (array $row) use ($column): ValueCountDTO {
                $reader = new RowReader($row);
                // Only the error code is optional.
                $value = $column === 'error_code' ? $reader->nullableString($column) : $reader->requiredString($column);

                return new ValueCountDTO($value, $reader->requiredInt('events'));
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
    private function topRows(string $columns, DeliveryOperationsAdminQueryRequestDTO $request, int $top): array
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
    private function rows(string $select, DeliveryOperationsAdminQueryRequestDTO $request, string $end = ''): array
    {
        $filtered = $this->filters->buildFilteredWhereAndParams($request);

        return StatementExecutor::fetchAll(StatementExecutor::execute(
            $this->pdo,
            "SELECT $select FROM " . self::TABLE . $filtered['whereSql'] . $end,
            $filtered['params'],
        ));
    }

    private static function storageFailure(PDOException|RowHydrationException $e): DeliveryOperationsStorageException
    {
        return new DeliveryOperationsStorageException(
            message: ($e instanceof PDOException ? 'Failed to query DeliveryOperations records: ' : 'Failed to map DeliveryOperations row: ') . $e->getMessage(),
            previous: $e,
        );
    }
}
