<?php

declare(strict_types=1);

namespace Maatify\EventLogging\BehaviorTrace\Repository\Mysql;

use Maatify\EventLogging\BehaviorTrace\Builder\BehaviorTraceAdminQueryDescriptorBuilder;
use Maatify\EventLogging\BehaviorTrace\Criteria\BehaviorTraceAdminQueryRequestDTO;
use Maatify\EventLogging\BehaviorTrace\DTO\BehaviorTraceAdminPageResultDTO;
use Maatify\EventLogging\BehaviorTrace\DTO\BehaviorTraceViewDTO;
use Maatify\EventLogging\BehaviorTrace\Exception\BehaviorTraceAdminQueryExecutionException;
use Maatify\EventLogging\BehaviorTrace\Exception\BehaviorTraceStorageException;
use Maatify\EventLogging\BehaviorTrace\Mapper\BehaviorTraceRowMapper;
use Maatify\EventLogging\BehaviorTrace\Repository\BehaviorTraceAdminQueryInterface;
use Maatify\EventLogging\Common\Repository\Mysql\EventTables;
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

/** Reads admin pages from the MySQL table `maa_event_logging_behavior_trace`, and from its archive table if the host wants it. */
final class BehaviorTraceAdminQueryMysqlRepository implements BehaviorTraceAdminQueryInterface
{
    private BehaviorTraceRowMapper $mapper;

    private BehaviorTraceAdminQueryDescriptorBuilder $descriptorBuilder;

    private PdoPaginator $paginator;

    /** @param bool $includeArchive Whether to read the archive table as well, which must then exist. */
    public function __construct(private PDO $pdo, bool $includeArchive = false)
    {
        $this->mapper = new BehaviorTraceRowMapper();
        $this->descriptorBuilder = new BehaviorTraceAdminQueryDescriptorBuilder($includeArchive);
        $this->paginator = new PdoPaginator();
    }

    /**
     * Uses 20 events per page by default and allows 1 to 200. It never starts or ends a transaction.
     *
     * @throws BehaviorTraceStorageException When the database fails or a stored row is invalid.
     * @throws BehaviorTraceAdminQueryExecutionException When the pagination library rejects the query.
     */
    public function paginate(
        BehaviorTraceAdminQueryRequestDTO $request,
    ): BehaviorTraceAdminPageResultDTO {
        $pageRequest = new PageRequest(
            page: $request->page,
            perPage: $request->perPage,
            sortBy: $request->sortBy,
            sortDirection: $request->sortDirection,
        );

        try {
            $descriptor = $this->descriptorBuilder->build($request);
            $paginationConfig = $this->createPaginationConfig();

            $result = $this->paginator->paginate(
                $this->pdo,
                $descriptor,
                $pageRequest,
                $paginationConfig,
                fn(array $row): BehaviorTraceViewDTO => $this->mapRow($row),
            );
        } catch (PaginationExecutionException|PDOException $exception) {
            throw new BehaviorTraceStorageException(
                message: 'Failed to query BehaviorTrace records: '
                    . $exception->getMessage(),
                previous: $exception,
            );
        } catch (
            InvalidPaginationConfigurationException
            |InvalidPaginationQueryException $exception
        ) {
            throw BehaviorTraceAdminQueryExecutionException::executionFailed(
                $exception,
            );
        }

        return new BehaviorTraceAdminPageResultDTO(
            items: $result->data,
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

    /**
     * @param array<string, mixed> $row
     * @throws BehaviorTraceStorageException When the stored row is invalid.
     */
    private function mapRow(array $row): BehaviorTraceViewDTO
    {
        try {
            return $this->mapper->map($row);
        } catch (RowHydrationException $exception) {
            throw new BehaviorTraceStorageException(
                message: 'Failed to map BehaviorTrace row: '
                    . $exception->getMessage(),
                previous: $exception,
            );
        }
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
            defaultPerPage: EventTables::DEFAULT_PER_PAGE,
            minPerPage: 1,
            maxPerPage: EventTables::MAX_PER_PAGE,
        );
    }
}
