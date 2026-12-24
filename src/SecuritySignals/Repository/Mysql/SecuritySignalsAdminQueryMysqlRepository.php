<?php

declare(strict_types=1);

namespace Maatify\EventLogging\SecuritySignals\Repository\Mysql;

use Maatify\EventLogging\Exception\RowHydrationException;
use Maatify\EventLogging\SecuritySignals\Builder\SecuritySignalsAdminQueryDescriptorBuilder;
use Maatify\EventLogging\SecuritySignals\Criteria\SecuritySignalsAdminQueryRequestDTO;
use Maatify\EventLogging\SecuritySignals\DTO\SecuritySignalsAdminPageResultDTO;
use Maatify\EventLogging\SecuritySignals\DTO\SecuritySignalsViewDTO;
use Maatify\EventLogging\SecuritySignals\Exception\SecuritySignalsAdminQueryExecutionException;
use Maatify\EventLogging\SecuritySignals\Exception\SecuritySignalsStorageException;
use Maatify\EventLogging\SecuritySignals\Mapper\SecuritySignalsRowMapper;
use Maatify\EventLogging\SecuritySignals\Repository\SecuritySignalsAdminQueryInterface;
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

/** Reads admin pages from the MySQL table `maa_event_logging_security_signals`. */
final class SecuritySignalsAdminQueryMysqlRepository implements SecuritySignalsAdminQueryInterface
{
    private SecuritySignalsRowMapper $mapper;
    private SecuritySignalsAdminQueryDescriptorBuilder $descriptorBuilder;
    private PdoPaginator $paginator;

    public function __construct(private PDO $pdo)
    {
        $this->mapper = new SecuritySignalsRowMapper();
        $this->descriptorBuilder = new SecuritySignalsAdminQueryDescriptorBuilder();
        $this->paginator = new PdoPaginator();
    }

    /**
     * Uses 20 events per page by default and allows 1 to 200. It never starts or ends a transaction.
     *
     * @throws SecuritySignalsStorageException When the database fails or a stored row is invalid.
     * @throws SecuritySignalsAdminQueryExecutionException When the pagination library rejects the query.
     */
    public function paginate(
        SecuritySignalsAdminQueryRequestDTO $request,
    ): SecuritySignalsAdminPageResultDTO {
        $pageRequest = new PageRequest(
            page: $request->page,
            perPage: $request->perPage,
            sortBy: $request->sortBy,
            sortDirection: $request->sortDirection,
        );

        try {
            $result = $this->paginator->paginate(
                $this->pdo,
                $this->descriptorBuilder->build($request),
                $pageRequest,
                $this->createPaginationConfig(),
                fn(array $row): SecuritySignalsViewDTO => $this->mapRow($row),
            );
        } catch (PaginationExecutionException|PDOException $exception) {
            throw new SecuritySignalsStorageException(
                message: 'Failed to query SecuritySignals records: ' . $exception->getMessage(),
                previous: $exception,
            );
        } catch (
            InvalidPaginationConfigurationException
            |InvalidPaginationQueryException $exception
        ) {
            throw SecuritySignalsAdminQueryExecutionException::executionFailed($exception);
        }

        return new SecuritySignalsAdminPageResultDTO(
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
     * @throws SecuritySignalsStorageException When the stored row is invalid.
     */
    private function mapRow(array $row): SecuritySignalsViewDTO
    {
        try {
            return $this->mapper->map($row);
        } catch (RowHydrationException $exception) {
            throw new SecuritySignalsStorageException(
                message: 'Failed to map SecuritySignals row: ' . $exception->getMessage(),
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
            defaultPerPage: 20,
            minPerPage: 1,
            maxPerPage: 200,
        );
    }
}
