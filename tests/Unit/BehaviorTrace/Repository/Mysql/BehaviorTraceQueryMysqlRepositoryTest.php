<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\BehaviorTrace\Repository\Mysql;

use DateTimeImmutable;
use DateTimeZone;
use Maatify\EventLogging\BehaviorTrace\Criteria\BehaviorTraceQueryDTO;
use Maatify\EventLogging\BehaviorTrace\Criteria\BehaviorTraceCursorDTO;
use Maatify\EventLogging\BehaviorTrace\Exception\BehaviorTraceStorageException;
use Maatify\EventLogging\BehaviorTrace\Mapper\BehaviorTraceRowMapper;
use Maatify\EventLogging\BehaviorTrace\Repository\Mysql\BehaviorTraceQueryMysqlRepository;
use Maatify\EventLogging\Tests\Support\FakePdo;
use Maatify\EventLogging\Tests\Support\ThrowingStatementPdo;
use PHPUnit\Framework\TestCase;

class BehaviorTraceQueryMysqlRepositoryTest extends TestCase
{
    public function testFindWithNoFiltersReturnsDefaultQuery(): void
    {
        $pdo = new FakePdo();
        $repository = new BehaviorTraceQueryMysqlRepository($pdo);

        $query = new BehaviorTraceQueryDTO(limit: 50);
        $repository->find($query);

        $this->assertNotNull($pdo->lastStatement);
        $this->assertEquals(
            'SELECT ' . BehaviorTraceRowMapper::COLUMNS . ' FROM maa_event_logging_behavior_trace ORDER BY occurred_at DESC, id DESC LIMIT 50',
            $pdo->lastStatement->queryString,
        );
        $this->assertEmpty($pdo->lastStatement->executedParams);
    }

    public function testFindWithFiltersConstructsCorrectWhereClause(): void
    {
        $pdo = new FakePdo();
        $repository = new BehaviorTraceQueryMysqlRepository($pdo);

        $query = new BehaviorTraceQueryDTO(
            actorType: 'user',
            actorId: 123,
            entityType: 'button',
            entityId: 456,
            action: 'click',
            requestId: 'req_1',
            correlationId: 'corr_1',
            after: new DateTimeImmutable('2024-01-01 00:00:00', new DateTimeZone('UTC')),
            before: new DateTimeImmutable('2024-01-02 00:00:00', new DateTimeZone('UTC')),
            limit: 10,
        );

        $repository->find($query);

        $this->assertNotNull($pdo->lastStatement);
        $this->assertStringContainsString('WHERE actor_type = :actor_type AND actor_id = :actor_id AND entity_type = :entity_type AND entity_id = :entity_id AND action = :action AND request_id = :request_id AND correlation_id = :correlation_id AND occurred_at >= :after AND occurred_at <= :before', $pdo->lastStatement->queryString);

        $params = $pdo->lastStatement->executedParams;
        $this->assertEquals('user', $params['actor_type']);
        $this->assertEquals('123', $params['actor_id']);
        $this->assertEquals('button', $params['entity_type']);
        $this->assertEquals('456', $params['entity_id']);
        $this->assertEquals('click', $params['action']);
        $this->assertEquals('req_1', $params['request_id']);
        $this->assertEquals('corr_1', $params['correlation_id']);
    }

    public function testFindWithCursorAppliesCursorConditions(): void
    {
        $pdo = new FakePdo();
        $repository = new BehaviorTraceQueryMysqlRepository($pdo);

        $query = new BehaviorTraceQueryDTO(
            cursorOccurredAt: new DateTimeImmutable('2024-01-01 12:00:00', new DateTimeZone('UTC')),
            cursorId: 999,
            limit: 10,
        );

        $repository->find($query);

        $this->assertNotNull($pdo->lastStatement);
        $this->assertStringContainsString('WHERE (occurred_at < :cursor_at_before OR (occurred_at = :cursor_at_equal AND id < :cursor_id))', $pdo->lastStatement->queryString);
        $this->assertSame('2024-01-01 12:00:00.000000', $pdo->lastStatement->executedParams['cursor_at_before']);
        $this->assertSame('2024-01-01 12:00:00.000000', $pdo->lastStatement->executedParams['cursor_at_equal']);
        $this->assertSame(999, $pdo->lastStatement->executedParams['cursor_id']);
    }

    public function testFindMapsRowsToDtoCorrectly(): void
    {
        $mockStatement = $this->createMock(\PDOStatement::class);
        $mockStatement->method('execute')->willReturn(true);
        $mockStatement->method('errorCode')->willReturn('00000');
        $mockStatement->method('fetchAll')->willReturn([
            [
                'id' => 1,
                'event_id' => 'evt_1',
                'action' => 'click',
                'entity_type' => 'button',
                'entity_id' => '456',
                'actor_type' => 'USER',
                'actor_id' => '123',
                'correlation_id' => 'corr_1',
                'request_id' => 'req_1',
                'route_name' => 'home',
                'ip_address' => '127.0.0.1',
                'user_agent' => 'Browser',
                'metadata' => '{"foo":"bar"}',
                'occurred_at' => '2024-01-01 12:00:00.000000',
            ],
        ]);

        $mockPdo = $this->createMock(\PDO::class);
        $mockPdo->method('prepare')->willReturn($mockStatement);

        $repository = new BehaviorTraceQueryMysqlRepository($mockPdo);
        $results = $repository->find(new BehaviorTraceQueryDTO(limit: 10));

        $this->assertCount(1, $results);
        $dto = $results[0];
        $this->assertEquals(1, $dto->id);
        $this->assertEquals('evt_1', $dto->eventId);
        $this->assertEquals('click', $dto->action);
        $this->assertEquals('USER', $dto->actorType);
        $this->assertEquals('123', $dto->actorId);
        $this->assertEquals(['foo' => 'bar'], $dto->metadata);
    }

    public function testFindHandlesCorruptJsonByReturningNull(): void
    {
        $mockStatement = $this->createMock(\PDOStatement::class);
        $mockStatement->method('execute')->willReturn(true);
        $mockStatement->method('errorCode')->willReturn('00000');
        $mockStatement->method('fetchAll')->willReturn([
            [
                'id' => 1,
                'event_id' => 'evt_1',
                'actor_type' => 'USER',
                'action' => 'update',
                'metadata' => '{corrupt_json',
                'occurred_at' => '2024-01-01 12:00:00.000000',
            ],
        ]);

        $mockPdo = $this->createMock(\PDO::class);
        $mockPdo->method('prepare')->willReturn($mockStatement);

        $repository = new BehaviorTraceQueryMysqlRepository($mockPdo);
        $results = $repository->find(new BehaviorTraceQueryDTO(limit: 10));

        $this->assertCount(1, $results);
        $this->assertNull($results[0]->metadata);
    }

    public function testReadYieldsEveryRow(): void
    {
        $mockStatement = $this->createMock(\PDOStatement::class);
        $mockStatement->method('execute')->willReturn(true);
        $mockStatement->method('errorCode')->willReturn('00000');

        // Simulate fetching two rows then false
        $mockStatement->method('fetch')->willReturnOnConsecutiveCalls(
            [
                'id' => 1,
                'event_id' => 'evt_1',
                'actor_type' => 'USER',
                'action' => 'update',
                'metadata' => '{}',
                'occurred_at' => '2024-01-01 12:00:00.000000',
            ],
            [
                'id' => 2,
                'event_id' => 'evt_2',
                'actor_type' => 'USER',
                'action' => 'update',
                'metadata' => '{}',
                'occurred_at' => '2024-01-01 12:00:01.000000',
            ],
            false,
        );

        $mockPdo = $this->createMock(\PDO::class);
        $mockPdo->method('prepare')->willReturn($mockStatement);

        $repository = new BehaviorTraceQueryMysqlRepository($mockPdo);
        $cursor = new BehaviorTraceCursorDTO(new DateTimeImmutable('2024-01-01 11:00:00', new DateTimeZone('UTC')), 0);
        $generator = $repository->read($cursor, 10);

        $results = iterator_to_array($generator);

        $this->assertCount(2, $results);
        $this->assertEquals('evt_1', $results[0]->eventId);
        $this->assertEquals('evt_2', $results[1]->eventId);
    }

    public function testFindThrowsStorageExceptionOnPdoFailure(): void
    {
        $pdo = new ThrowingStatementPdo();
        $repository = new BehaviorTraceQueryMysqlRepository($pdo);

        $this->expectException(BehaviorTraceStorageException::class);
        $this->expectExceptionMessage('Failed to query BehaviorTrace records');

        $repository->find(new BehaviorTraceQueryDTO(limit: 10));
    }

    public function testFindReturnsEmptyArrayOnEmptyResult(): void
    {
        $mockStatement = $this->createMock(\PDOStatement::class);
        $mockStatement->method('execute')->willReturn(true);
        $mockStatement->method('errorCode')->willReturn('00000');
        $mockStatement->method('fetchAll')->willReturn([]);

        $mockPdo = $this->createMock(\PDO::class);
        $mockPdo->method('prepare')->willReturn($mockStatement);

        $repository = new BehaviorTraceQueryMysqlRepository($mockPdo);
        $results = $repository->find(new BehaviorTraceQueryDTO(limit: 10));

        $this->assertEmpty($results);
    }
}
