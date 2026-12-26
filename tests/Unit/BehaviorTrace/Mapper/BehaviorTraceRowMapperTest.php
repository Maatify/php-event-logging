<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\BehaviorTrace\Mapper;

use Maatify\EventLogging\BehaviorTrace\Mapper\BehaviorTraceRowMapper;
use PHPUnit\Framework\TestCase;

final class BehaviorTraceRowMapperTest extends TestCase
{
    private const array REQUIRED = [
        'id' => 1,
        'event_id' => 'evt',
        'action' => 'update',
        'actor_type' => 'USER',
        'occurred_at' => '2024-01-01 00:00:00',
    ];

    public function testMapsFullRowAndCastsNumericIds(): void
    {
        $dto = (new BehaviorTraceRowMapper())->map([
            'id' => '5',
            'event_id' => 'evt',
            'actor_type' => 'user',
            'actor_id' => '10',
            'action' => 'view',
            'entity_type' => 'doc',
            'entity_id' => '20',
            'correlation_id' => 'corr',
            'request_id' => 'req',
            'route_name' => 'route',
            'ip_address' => '127.0.0.1',
            'user_agent' => 'agent',
            'metadata' => '{"ok":true}',
            'occurred_at' => '2024-01-01 12:00:00.000000',
        ]);

        $this->assertSame(5, $dto->id);
        $this->assertSame('evt', $dto->eventId);
        $this->assertSame('view', $dto->action);
        $this->assertSame('10', $dto->actorId);
        $this->assertSame('20', $dto->entityId);
        $this->assertSame('user', $dto->actorType);
        $this->assertSame(['ok' => true], $dto->metadata);
        $this->assertSame('2024-01-01 12:00:00.000000', $dto->occurredAt->format('Y-m-d H:i:s.u'));
    }

    public function testPreservesNumericAndListMetadataShape(): void
    {
        $dto = (new BehaviorTraceRowMapper())->map([
            ...self::REQUIRED,
            'metadata' => '{"items":[{"password":"stored","visible":"value"},"second"],"values":[1,2,3]}',
        ]);

        $this->assertSame([
            'items' => [
                ['password' => 'stored', 'visible' => 'value'],
                'second',
            ],
            'values' => [1, 2, 3],
        ], $dto->metadata);
    }
}
