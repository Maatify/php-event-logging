<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\AuditTrail\Repository\Mysql;

use Maatify\EventLogging\AuditTrail\Criteria\AuditTrailAdminQueryRequestDTO;
use Maatify\EventLogging\AuditTrail\Exception\AuditTrailStorageException;
use Maatify\EventLogging\AuditTrail\Repository\Mysql\AuditTrailAdminQueryMysqlRepository;
use Maatify\PhpPersistence\Pagination\Exception\PaginationExecutionException;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;

final class AuditTrailAdminQueryMysqlRepositoryTest extends TestCase
{
    public function testPdoExceptionIsTranslatedToAuditTrailStorageExceptionWithPrevious(): void
    {
        $pdo = $this->createMock(PDO::class);
        $previous = new PDOException('database down');
        $pdo->method('prepare')->willThrowException($previous);

        $repository = new AuditTrailAdminQueryMysqlRepository($pdo);

        try {
            $repository->paginate(new AuditTrailAdminQueryRequestDTO());
            $this->fail('Expected storage exception.');
        } catch (AuditTrailStorageException $exception) {
            $this->assertSame('Failed to query audit trail: database down', $exception->getMessage());
            $this->assertSame($previous, $exception->getPrevious());
        }
    }

    public function testPaginationExecutionExceptionIsTranslatedToAuditTrailStorageExceptionWithPrevious(): void
    {
        $pdo = $this->createMock(PDO::class);
        $pdo->method('prepare')->willReturn(false);

        $repository = new AuditTrailAdminQueryMysqlRepository($pdo);

        try {
            $repository->paginate(new AuditTrailAdminQueryRequestDTO());
            self::fail('Expected AuditTrailStorageException.');
        } catch (AuditTrailStorageException $exception) {
            self::assertSame(
                'Failed to query audit trail: Failed to prepare pagination query.',
                $exception->getMessage(),
            );

            self::assertInstanceOf(
                PaginationExecutionException::class,
                $exception->getPrevious(),
            );
        }
    }
}
