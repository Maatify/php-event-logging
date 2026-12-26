<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Regression\DeliveryOperations\Repository\Mysql;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Maatify\EventLogging\DeliveryOperations\Criteria\DeliveryOperationsQueryDTO;
use Maatify\EventLogging\DeliveryOperations\Exception\DeliveryOperationsStorageException;
use Maatify\EventLogging\DeliveryOperations\Repository\Mysql\DeliveryOperationsQueryMysqlRepository;
use PDO;
use PDOException;
use PDOStatement;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\MockObject\MockObject;

final class DeliveryOperationsQueryMysqlRepositoryRegressionTest extends TestCase
{
    /** @var PDO&MockObject */
    private PDO $pdo;
    /** @var PDOStatement&MockObject */
    private PDOStatement $statement;
    private DeliveryOperationsQueryMysqlRepository $repository;

    protected function setUp(): void
    {
        $this->pdo = $this->createMock(PDO::class);
        $this->statement = $this->createMock(PDOStatement::class);
        $this->statement->method('errorCode')->willReturn('00000');
        $this->repository = new DeliveryOperationsQueryMysqlRepository($this->pdo);
    }

    public function testPrimitiveRepositoryBuildsCorrectSqlAndPreservesLimitWithoutClamping(): void
    {
        $this->pdo->expects($this->once())
            ->method('prepare')
            ->with($this->callback(function (string $sql) {
                return str_contains($sql, 'SELECT * FROM maa_event_logging_delivery_operations')
                    && str_contains($sql, 'WHERE actor_type = :actor_type AND actor_id = :actor_id AND target_type = :target_type AND target_id = :target_id AND channel = :channel AND operation_type = :operation_type AND status = :status AND request_id = :request_id AND correlation_id = :correlation_id AND occurred_at >= :after AND occurred_at <= :before AND (occurred_at < :cursor_at_before OR (occurred_at = :cursor_at_equal AND id < :cursor_id))')
                    && str_contains($sql, 'ORDER BY occurred_at DESC, id DESC LIMIT 500');
            }))
            ->willReturn($this->statement);

        $this->statement->expects($this->once())
            ->method('execute')
            ->with([
                'actor_type' => 'act-1',
                'actor_id' => '42',
                'target_type' => 'tar-1',
                'target_id' => '43',
                'channel' => 'chan-1',
                'operation_type' => 'op-1',
                'status' => 'stat-1',
                'request_id' => 'req-1',
                'correlation_id' => 'cor-1',
                'after' => '2023-01-01 00:00:00.000000',
                'before' => '2023-01-02 00:00:00.000000',
                'cursor_at_before' => '2023-01-01 12:00:00.000000',
                'cursor_at_equal' => '2023-01-01 12:00:00.000000',
                'cursor_id' => 99,
            ])
            ->willReturn(true);

        $this->statement->expects($this->once())
            ->method('fetchAll')
            ->willReturn([]);

        $query = new DeliveryOperationsQueryDTO(
            actorType: 'act-1',
            actorId: 42,
            targetType: 'tar-1',
            targetId: 43,
            channel: 'chan-1',
            operationType: 'op-1',
            status: 'stat-1',
            correlationId: 'cor-1',
            requestId: 'req-1',
            after: new DateTimeImmutable('2023-01-01', new DateTimeZone('UTC')),
            before: new DateTimeImmutable('2023-01-02', new DateTimeZone('UTC')),
            cursorOccurredAt: new DateTimeImmutable('2023-01-01 12:00:00', new DateTimeZone('UTC')),
            cursorId: 99,
            limit: 500, // Above the maximum of an admin page: cursor reads have no upper limit.
        );

        $this->repository->find($query);
    }

    public function testPrimitiveRepositoryPDOExceptionMapping(): void
    {
        $this->pdo->expects($this->once())
            ->method('prepare')
            ->willThrowException(new PDOException('PDO failure'));

        $this->expectException(DeliveryOperationsStorageException::class);
        $this->expectExceptionMessage('Failed to query DeliveryOperations records: PDO failure');

        try {
            $this->repository->find(new DeliveryOperationsQueryDTO());
        } catch (DeliveryOperationsStorageException $e) {
            $this->assertInstanceOf(PDOException::class, $e->getPrevious());
            throw $e;
        }
    }

    public function testPrimitiveRepositoryMapperExceptionMapping(): void
    {
        $this->pdo->method('prepare')->willReturn($this->statement);
        $this->statement->method('execute')->willReturn(true);
        $this->statement->method('fetchAll')->willReturn([
            [
                'occurred_at' => 'invalid-date',
            ],
        ]);

        $this->expectException(DeliveryOperationsStorageException::class);
        $this->expectExceptionMessage('Failed to map DeliveryOperations row:');

        try {
            $this->repository->find(new DeliveryOperationsQueryDTO());
        } catch (DeliveryOperationsStorageException $e) {
            $this->assertInstanceOf(Exception::class, $e->getPrevious());
            throw $e;
        }
    }

    public function testDtoPreservesPrimitiveSignatureAndDefaults(): void
    {
        $ref = new \ReflectionClass(DeliveryOperationsQueryDTO::class);
        $constructor = $ref->getConstructor();

        $this->assertNotNull($constructor);

        $params = $constructor->getParameters();
        $paramNames = array_map(fn(\ReflectionParameter $p) => $p->getName(), $params);

        $expected = [
            'after',
            'before',
            'actorType',
            'actorId',
            'targetType',
            'targetId',
            'channel',
            'operationType',
            'status',
            'requestId',
            'correlationId',
            'cursorOccurredAt',
            'cursorId',
            'limit',
        ];

        $this->assertSame($expected, $paramNames);

        // Assert all but limit are nullable
        foreach ($params as $param) {
            $paramType = $param->getType();
            $this->assertNotNull($paramType);

            if ($param->getName() === 'limit') {
                $this->assertFalse($paramType->allowsNull());
                $this->assertTrue($param->isDefaultValueAvailable());
                $this->assertSame(50, $param->getDefaultValue());
            } else {
                $this->assertTrue($paramType->allowsNull());
                $this->assertTrue($param->isDefaultValueAvailable());
                $this->assertNull($param->getDefaultValue());
            }
        }
    }
}
