<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\AuthoritativeAudit\Mapper;

use Maatify\EventLogging\AuthoritativeAudit\Mapper\AuthoritativeAuditRowMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(AuthoritativeAuditRowMapper::class)]
final class AuthoritativeAuditRowMapperTest extends TestCase
{
    private AuthoritativeAuditRowMapper $mapper;

    protected function setUp(): void
    {
        $this->mapper = new AuthoritativeAuditRowMapper();
    }

    public function testItIsInternalAndFinal(): void
    {
        $reflector = new ReflectionClass(AuthoritativeAuditRowMapper::class);

        $this->assertTrue($reflector->isFinal());
        $this->assertStringContainsString('@internal', (string) $reflector->getDocComment());
    }

    public function testItMapsFullValidRow(): void
    {
        $row = [
            'id' => '123',
            'event_id' => 'uuid-1',
            'actor_type' => 'sys',
            'actor_id' => '42',
            'action' => 'update',
            'target_type' => 'file',
            'target_id' => '100',
            'risk_level' => 'HIGH',
            'ip_address' => '127.0.0.1',
            'user_agent' => 'test-agent',
            'correlation_id' => 'corr-1',
            'changes' => '{"foo": "bar"}',
            'occurred_at' => '2023-01-01 10:00:00.123456',
        ];

        $dto = $this->mapper->map($row);

        $this->assertSame(123, $dto->id);
        $this->assertSame('uuid-1', $dto->eventId);
        $this->assertSame('sys', $dto->actorType);
        $this->assertSame('42', $dto->actorId);
        $this->assertSame('update', $dto->action);
        $this->assertSame('file', $dto->targetType);
        $this->assertSame('100', $dto->targetId);
        $this->assertSame('HIGH', $dto->riskLevel);
        $this->assertSame('127.0.0.1', $dto->ipAddress);
        $this->assertSame('test-agent', $dto->userAgent);
        $this->assertSame('corr-1', $dto->correlationId);
        $this->assertSame(['foo' => 'bar'], $dto->changes);

        $this->assertSame('2023-01-01 10:00:00.123456', $dto->occurredAt->format('Y-m-d H:i:s.u'));
        $this->assertSame('UTC', $dto->occurredAt->getTimezone()->getName());
    }
}
