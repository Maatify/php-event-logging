<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DeliveryOperations\Repository\Mysql;

use Maatify\EventLogging\DeliveryOperations\Builder\DeliveryOperationsAdminQueryDescriptorBuilder;
use Maatify\EventLogging\DeliveryOperations\Criteria\DeliveryOperationsAdminQueryRequestDTO;
use Maatify\EventLogging\DeliveryOperations\DTO\DeliveryOperationsAdminPageResultDTO;
use Maatify\EventLogging\DeliveryOperations\DTO\DeliveryOperationsViewDTO;
use Maatify\EventLogging\DeliveryOperations\Exception\DeliveryOperationsAdminQueryExecutionException;
use Maatify\EventLogging\DeliveryOperations\Exception\DeliveryOperationsStorageException;
use Maatify\EventLogging\DeliveryOperations\Mapper\DeliveryOperationsRowMapper;
use Maatify\EventLogging\DeliveryOperations\Repository\DeliveryOperationsAdminQueryInterface;
use Maatify\EventLogging\Exception\RowHydrationException;
use Maatify\PhpPersistence\Pagination\Config\PaginationConfig;
use Maatify\PhpPersistence\Pagination\Criteria\PageRequest;
use Maatify\PhpPersistence\Pagination\Enum\SortDirectionEnum;
use Maatify\PhpPersistence\Pagination\Exception\InvalidPaginationConfigurationException;
use Maatify\PhpPersistence\Pagination\Exception\InvalidPaginationQueryException;
use Maatify\PhpPersistence\Pagination\Exception\PaginationExecutionException;
use Maatify\PhpPersistence\Pagination\Repository\PdoPaginator;
use Maatify\PhpPersistence\Pagination\ValueObject\SortWhitelist;

/** Reads admin pages from the MySQL table `maa_event_logging_delivery_operations`. */
final class DeliveryOperationsAdminQueryMysqlRepository implements DeliveryOperationsAdminQueryInterface
{
    private PdoPaginator $paginator;
    private DeliveryOperationsRowMapper $mapper;
    private DeliveryOperationsAdminQueryDescriptorBuilder $descriptorBuilder;

    public function __construct(private readonly \PDO $pdo)
    {
        $this->paginator = new PdoPaginator();
        $this->mapper = new DeliveryOperationsRowMapper();
        $this->descriptorBuilder = new DeliveryOperationsAdminQueryDescriptorBuilder();
    }

    /**
     * Uses 20 events per page by default and allows 1 to 200. It never starts or ends a transaction.
     *
     * @throws DeliveryOperationsStorageException When the database fails or a stored row is invalid.
     * @throws DeliveryOperationsAdminQueryExecutionException When the pagination library rejects the query.
     */
    public function paginate(DeliveryOperationsAdminQueryRequestDTO $request): DeliveryOperationsAdminPageResultDTO
    {
        try {
            $config = new PaginationConfig(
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

            $pageRequest = new PageRequest(
                page: $request->page,
                perPage: $request->perPage,
                sortBy: $request->sortBy,
                sortDirection: $request->sortDirection,
            );

            $descriptor = $this->descriptorBuilder->build($request);

            $pageResult = $this->paginator->paginate(
                $this->pdo,
                $descriptor,
                $pageRequest,
                $config,
                fn(array $row) => $this->mapRow($row),
            );

            return new DeliveryOperationsAdminPageResultDTO(
                $pageResult->data,
                $pageResult->page,
                $pageResult->perPage,
                $pageResult->total,
                $pageResult->filtered,
                $pageResult->totalPages,
                $pageResult->hasNext,
                $pageResult->hasPrevious,
                $pageResult->sortBy,
                $pageResult->sortDirection->value,
            );
        } catch (InvalidPaginationConfigurationException|InvalidPaginationQueryException $e) {
            throw DeliveryOperationsAdminQueryExecutionException::executionFailed($e);
        } catch (PaginationExecutionException|\PDOException $e) {
            throw new DeliveryOperationsStorageException('Failed to query DeliveryOperations records: ' . $e->getMessage(), previous: $e);
        }
    }

    /**
     * @param array<string, mixed> $row
     * @return DeliveryOperationsViewDTO
     * @throws DeliveryOperationsStorageException When the stored row is invalid.
     */
    private function mapRow(array $row): DeliveryOperationsViewDTO
    {
        try {
            return $this->mapper->map($row);
        } catch (RowHydrationException $e) {
            throw new DeliveryOperationsStorageException('Failed to map DeliveryOperations row: ' . $e->getMessage(), previous: $e);
        }
    }
}
