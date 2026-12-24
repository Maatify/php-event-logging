<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DiagnosticsTelemetry\Repository\Mysql;

use Maatify\EventLogging\DiagnosticsTelemetry\Builder\DiagnosticsTelemetryAdminQueryDescriptorBuilder;
use Maatify\EventLogging\DiagnosticsTelemetry\Criteria\DiagnosticsTelemetryAdminQueryRequestDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\DTO\DiagnosticsTelemetryAdminPageResultDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\DTO\DiagnosticsTelemetryEventDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\Exception\DiagnosticsTelemetryAdminQueryExecutionException;
use Maatify\EventLogging\DiagnosticsTelemetry\Exception\DiagnosticsTelemetryStorageException;
use Maatify\EventLogging\DiagnosticsTelemetry\Mapper\DiagnosticsTelemetryRowMapper;
use Maatify\EventLogging\DiagnosticsTelemetry\Repository\DiagnosticsTelemetryAdminQueryInterface;
use Maatify\EventLogging\DiagnosticsTelemetry\Service\DiagnosticsTelemetryDefaultPolicy;
use Maatify\EventLogging\DiagnosticsTelemetry\Service\DiagnosticsTelemetryPolicyInterface;
use Maatify\EventLogging\Exception\RowHydrationException;
use Maatify\PhpPersistence\Pagination\Config\PaginationConfig;
use Maatify\PhpPersistence\Pagination\Criteria\PageRequest;
use Maatify\PhpPersistence\Pagination\Enum\SortDirectionEnum;
use Maatify\PhpPersistence\Pagination\Exception\InvalidPaginationConfigurationException;
use Maatify\PhpPersistence\Pagination\Exception\InvalidPaginationQueryException;
use Maatify\PhpPersistence\Pagination\Exception\PaginationExecutionException;
use Maatify\PhpPersistence\Pagination\Repository\PdoPaginator;
use Maatify\PhpPersistence\Pagination\ValueObject\SortWhitelist;
use PDO;
use PDOException;

/** Reads admin pages from the MySQL table `maa_event_logging_diagnostics_telemetry`. */
final class DiagnosticsTelemetryAdminQueryMysqlRepository implements DiagnosticsTelemetryAdminQueryInterface
{
    private DiagnosticsTelemetryRowMapper $mapper;
    private DiagnosticsTelemetryAdminQueryDescriptorBuilder $descriptorBuilder;
    private PdoPaginator $paginator;

    /**
     * @param DiagnosticsTelemetryPolicyInterface|null $policy Converts the stored actor type and severity. Null uses
     *     the default policy.
     */
    public function __construct(
        private readonly PDO $pdo,
        ?DiagnosticsTelemetryPolicyInterface $policy = null,
    ) {
        $effectivePolicy = $policy ?? new DiagnosticsTelemetryDefaultPolicy();
        $this->mapper = new DiagnosticsTelemetryRowMapper($effectivePolicy);
        $this->descriptorBuilder = new DiagnosticsTelemetryAdminQueryDescriptorBuilder();
        $this->paginator = new PdoPaginator();
    }

    /**
     * Uses 20 events per page by default and allows 1 to 200. It never starts or ends a transaction. An exception
     * from the host policy reaches the caller unchanged.
     *
     * @throws DiagnosticsTelemetryStorageException When the database fails or a stored row is invalid.
     * @throws DiagnosticsTelemetryAdminQueryExecutionException When the pagination library rejects the query.
     */
    public function paginate(DiagnosticsTelemetryAdminQueryRequestDTO $request): DiagnosticsTelemetryAdminPageResultDTO
    {
        $pageRequest = new PageRequest(
            page: $request->page,
            perPage: $request->perPage,
            sortBy: $request->sortBy,
            sortDirection: $request->sortDirection,
        );

        try {
            // Rows are mapped after the storage boundary, so an exception from the host policy keeps its identity.
            $result = $this->paginator->paginate(
                $this->pdo,
                $this->descriptorBuilder->build($request),
                $pageRequest,
                $this->createPaginationConfig(),
                static fn(array $row): array => $row,
            );
        } catch (InvalidPaginationConfigurationException|InvalidPaginationQueryException $exception) {
            throw DiagnosticsTelemetryAdminQueryExecutionException::executionFailed($exception);
        } catch (PaginationExecutionException|PDOException $exception) {
            throw new DiagnosticsTelemetryStorageException('Failed to query DiagnosticsTelemetry records: ' . $exception->getMessage(), 0, $exception);
        }

        return new DiagnosticsTelemetryAdminPageResultDTO(
            items: array_map($this->mapRow(...), $result->data),
            page: $result->page,
            perPage: $result->perPage,
            total: $result->total,
            filtered: $result->filtered,
            totalPages: $result->totalPages,
            hasNext: $result->hasNext,
            hasPrevious: $result->hasPrevious,
            sortBy: $result->sortBy,
            sortDirection: $result->sortDirection->value,
        );
    }

    private function createPaginationConfig(): PaginationConfig
    {
        return new PaginationConfig(
            sortWhitelist: new SortWhitelist([
                'occurred_at' => 'occurred_at',
                'id' => 'id',
            ]),
            defaultSortBy: 'occurred_at',
            defaultSortDirection: SortDirectionEnum::Desc,
            tieBreakerSortBy: 'id',
            tieBreakerDirection: SortDirectionEnum::Desc,
            defaultPerPage: 20,
            minPerPage: 1,
            maxPerPage: 200,
        );
    }

    /**
     * @param array<string, mixed> $row
     * @throws DiagnosticsTelemetryStorageException When the stored row is invalid.
     */
    private function mapRow(array $row): DiagnosticsTelemetryEventDTO
    {
        try {
            return $this->mapper->map($row);
        } catch (RowHydrationException $exception) {
            throw new DiagnosticsTelemetryStorageException('Failed to map DiagnosticsTelemetry row: ' . $exception->getMessage(), 0, $exception);
        }
    }
}
