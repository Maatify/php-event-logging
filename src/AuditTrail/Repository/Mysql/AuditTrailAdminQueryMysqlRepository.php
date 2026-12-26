<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuditTrail\Repository\Mysql;

use Maatify\EventLogging\AuditTrail\Builder\AuditTrailAdminQueryDescriptorBuilder;
use Maatify\EventLogging\AuditTrail\Criteria\AuditTrailAdminQueryRequestDTO;
use Maatify\EventLogging\AuditTrail\DTO\AuditTrailAdminPageResultDTO;
use Maatify\EventLogging\AuditTrail\DTO\AuditTrailViewDTO;
use Maatify\EventLogging\AuditTrail\Exception\AuditTrailAdminQueryExecutionException;
use Maatify\EventLogging\AuditTrail\Exception\AuditTrailStorageException;
use Maatify\EventLogging\AuditTrail\Mapper\AuditTrailRowMapper;
use Maatify\EventLogging\AuditTrail\Repository\AuditTrailAdminQueryInterface;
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

/** Reads admin pages from the MySQL table `maa_event_logging_audit_trail`, and from its archive table if the host wants it. */
final class AuditTrailAdminQueryMysqlRepository implements AuditTrailAdminQueryInterface
{
    private AuditTrailRowMapper $mapper;
    private AuditTrailAdminQueryDescriptorBuilder $descriptorBuilder;
    private PdoPaginator $paginator;

    /** @param bool $includeArchive Whether to read the archive table as well, which must then exist. */
    public function __construct(private PDO $pdo, bool $includeArchive = false)
    {
        $this->mapper = new AuditTrailRowMapper();
        $this->descriptorBuilder = new AuditTrailAdminQueryDescriptorBuilder($includeArchive);
        $this->paginator = new PdoPaginator();
    }

    /**
     * Uses 20 events per page by default and allows 1 to 200. It never starts or ends a transaction.
     *
     * @throws AuditTrailStorageException When the database fails or a stored row is invalid.
     * @throws AuditTrailAdminQueryExecutionException When the pagination library rejects the query.
     */
    public function paginate(AuditTrailAdminQueryRequestDTO $request): AuditTrailAdminPageResultDTO
    {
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
                fn(array $row): AuditTrailViewDTO => $this->mapRow($row),
            );
        } catch (PaginationExecutionException|PDOException $e) {
            throw new AuditTrailStorageException(
                message: 'Failed to query audit trail: ' . $e->getMessage(),
                previous: $e,
            );
        } catch (InvalidPaginationConfigurationException|InvalidPaginationQueryException $e) {
            throw AuditTrailAdminQueryExecutionException::executionFailed($e);
        }

        return new AuditTrailAdminPageResultDTO(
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
     * @throws AuditTrailStorageException When the stored row is invalid.
     */
    private function mapRow(array $row): AuditTrailViewDTO
    {
        try {
            return $this->mapper->map($row);
        } catch (RowHydrationException $e) {
            throw new AuditTrailStorageException(
                message: 'Failed to map audit trail row: ' . $e->getMessage(),
                previous: $e,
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
