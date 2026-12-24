<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\DiagnosticsTelemetry\Repository\Mysql;

use Maatify\EventLogging\DiagnosticsTelemetry\Criteria\DiagnosticsTelemetryAdminQueryRequestDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\Exception\DiagnosticsTelemetryStorageException;
use Maatify\EventLogging\DiagnosticsTelemetry\Repository\Mysql\DiagnosticsTelemetryAdminQueryMysqlRepository;
use Maatify\PhpPersistence\Pagination\Exception\PaginationExecutionException;
use Maatify\PhpPersistence\Pagination\Config\PaginationConfig;
use Maatify\PhpPersistence\Pagination\Enum\SortDirectionEnum;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DiagnosticsTelemetryAdminQueryMysqlRepository::class)]
final class DiagnosticsTelemetryAdminQueryMysqlRepositoryTest extends TestCase
{
    public function testRepositoryUsesCanonicalPaginationConfiguration(): void
    {
        $pdo = $this->createMock(PDO::class);
        $repository = new DiagnosticsTelemetryAdminQueryMysqlRepository($pdo);

        $reflector = new \ReflectionClass($repository);
        $method = $reflector->getMethod('createPaginationConfig');

        /** @var PaginationConfig $config */
        $config = $method->invoke($repository);

        $this->assertSame('occurred_at', $config->defaultSortBy);
        $this->assertSame(SortDirectionEnum::Desc, $config->defaultSortDirection);
        $this->assertSame('id', $config->tieBreakerSortBy);
        $this->assertSame(SortDirectionEnum::Desc, $config->tieBreakerDirection);
        $this->assertSame(20, $config->defaultPerPage);
        $this->assertSame(1, $config->minPerPage);
        $this->assertSame(200, $config->maxPerPage);
        $this->assertSame('`occurred_at`', $config->sortWhitelist->quotedIdentifierFor('occurred_at'));
        $this->assertSame('`id`', $config->sortWhitelist->quotedIdentifierFor('id'));
    }

    public function testPdoExceptionIsTranslatedToStorageExceptionWithPrevious(): void
    {
        $pdo = $this->createMock(PDO::class);
        $previous = new PDOException('database down');
        $pdo->method('prepare')->willThrowException($previous);

        $repository = new DiagnosticsTelemetryAdminQueryMysqlRepository($pdo);

        try {
            $repository->paginate(new DiagnosticsTelemetryAdminQueryRequestDTO());
            $this->fail('Expected storage exception.');
        } catch (DiagnosticsTelemetryStorageException $exception) {
            $this->assertSame('Failed to query DiagnosticsTelemetry records: database down', $exception->getMessage());
            $this->assertSame($previous, $exception->getPrevious());
        }
    }

    public function testPaginationExecutionExceptionIsTranslatedToStorageExceptionWithPrevious(): void
    {
        $pdo = $this->createMock(PDO::class);
        $pdo->method('prepare')->willReturn(false);

        $repository = new DiagnosticsTelemetryAdminQueryMysqlRepository($pdo);

        try {
            $repository->paginate(new DiagnosticsTelemetryAdminQueryRequestDTO());
            self::fail('Expected DiagnosticsTelemetryStorageException.');
        } catch (DiagnosticsTelemetryStorageException $exception) {
            self::assertSame(
                'Failed to query DiagnosticsTelemetry records: Failed to prepare pagination query.',
                $exception->getMessage(),
            );
            self::assertInstanceOf(PaginationExecutionException::class, $exception->getPrevious());
        }
    }
}
