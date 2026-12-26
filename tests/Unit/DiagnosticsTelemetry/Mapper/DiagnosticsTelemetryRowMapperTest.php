<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\DiagnosticsTelemetry\Mapper;

use Maatify\EventLogging\DiagnosticsTelemetry\Mapper\DiagnosticsTelemetryRowMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(DiagnosticsTelemetryRowMapper::class)]
final class DiagnosticsTelemetryRowMapperTest extends TestCase
{
    private DiagnosticsTelemetryRowMapper $mapper;

    protected function setUp(): void
    {
        $this->mapper = new DiagnosticsTelemetryRowMapper();
    }

    public function testItIsInternalAndFinal(): void
    {
        $reflector = new ReflectionClass(DiagnosticsTelemetryRowMapper::class);

        $this->assertTrue($reflector->isFinal());
        $this->assertStringContainsString('@internal', (string) $reflector->getDocComment());
    }

    public function testItMapsFullValidRow(): void
    {
        $row = [
            'id' => '123',
            'event_id' => 'uuid-1',
            'event_key' => 'system_start',
            'severity' => 'notice',
            'actor_type' => 'sys',
            'actor_id' => '42',
            'correlation_id' => 'corr-1',
            'request_id' => 'req-1',
            'route_name' => 'api.start',
            'ip_address' => '127.0.0.1',
            'user_agent' => 'test-agent',
            'duration_ms' => '500',
            'metadata' => '{"foo": "bar", "num": 1}',
            'occurred_at' => '2023-01-01 10:00:00.123456',
        ];

        $dto = $this->mapper->map($row);

        $this->assertSame(123, $dto->id);
        $this->assertSame('uuid-1', $dto->eventId);
        $this->assertSame('system_start', $dto->eventKey);
        $this->assertSame('notice', $dto->severity);
        $this->assertSame('sys', $dto->actorType);
        $this->assertSame('42', $dto->actorId);
        $this->assertSame('corr-1', $dto->correlationId);
        $this->assertSame('req-1', $dto->requestId);
        $this->assertSame('api.start', $dto->routeName);
        $this->assertSame('127.0.0.1', $dto->ipAddress);
        $this->assertSame('test-agent', $dto->userAgent);
        $this->assertSame(500, $dto->durationMs);
        $this->assertSame(['foo' => 'bar', 'num' => 1], $dto->metadata);

        $this->assertSame('2023-01-01 10:00:00.123456', $dto->occurredAt->format('Y-m-d H:i:s.u'));
        $this->assertSame('UTC', $dto->occurredAt->getTimezone()->getName());
    }
}
