<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\BehaviorTrace\Repository\Mysql;

use Maatify\EventLogging\BehaviorTrace\Criteria\BehaviorTraceAdminQueryRequestDTO;
use Maatify\EventLogging\BehaviorTrace\Exception\BehaviorTraceStorageException;
use Maatify\EventLogging\BehaviorTrace\Repository\Mysql\BehaviorTraceAdminQueryMysqlRepository;
use Maatify\PhpPersistence\Pagination\Exception\PaginationExecutionException;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;

final class BehaviorTraceAdminQueryMysqlRepositoryTest extends TestCase
{
    public function testPdoExceptionIsTranslatedToStorageExceptionWithPrevious(): void
    {
        $pdo = $this->createMock(PDO::class);
        $previous = new PDOException('database down');
        $pdo->method('prepare')->willThrowException($previous);

        $repository = new BehaviorTraceAdminQueryMysqlRepository($pdo);

        try {
            $repository->paginate(new BehaviorTraceAdminQueryRequestDTO());
            $this->fail('Expected storage exception.');
        } catch (BehaviorTraceStorageException $exception) {
            $this->assertSame('Failed to query BehaviorTrace records: database down', $exception->getMessage());
            $this->assertSame($previous, $exception->getPrevious());
        }
    }

    public function testPaginationExecutionExceptionIsTranslatedToStorageExceptionWithPrevious(): void
    {
        $pdo = $this->createMock(PDO::class);
        $pdo->method('prepare')->willReturn(false);

        $repository = new BehaviorTraceAdminQueryMysqlRepository($pdo);

        try {
            $repository->paginate(new BehaviorTraceAdminQueryRequestDTO());
            self::fail('Expected BehaviorTraceStorageException.');
        } catch (BehaviorTraceStorageException $exception) {
            self::assertSame(
                'Failed to query BehaviorTrace records: Failed to prepare pagination query.',
                $exception->getMessage(),
            );
            self::assertInstanceOf(PaginationExecutionException::class, $exception->getPrevious());
        }
    }
}
