<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\DiagnosticsTelemetry\Infrastructure\Mysql;

use DateTimeZone;
use Maatify\EventLogging\DiagnosticsTelemetry\Contract\DiagnosticsTelemetryPolicyInterface;
use Maatify\EventLogging\DiagnosticsTelemetry\Infrastructure\Mysql\DiagnosticsTelemetryRowMapper;
use Maatify\EventLogging\DiagnosticsTelemetry\Recorder\DiagnosticsTelemetryDefaultPolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(DiagnosticsTelemetryRowMapper::class)]
final class DiagnosticsTelemetryRowMapperTest extends TestCase
{
    private DiagnosticsTelemetryRowMapper $mapper;
    private DiagnosticsTelemetryPolicyInterface $policy;

    protected function setUp(): void
    {
        $this->policy = new DiagnosticsTelemetryDefaultPolicy();
        $this->mapper = new DiagnosticsTelemetryRowMapper($this->policy);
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
            'severity' => 'WARNING',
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
        $this->assertSame('WARNING', $dto->severity->value());
        $this->assertSame('SYS', $dto->context->actorType->value()); // Default policy upcases
        $this->assertSame(42, $dto->context->actorId);
        $this->assertSame('corr-1', $dto->context->correlationId);
        $this->assertSame('req-1', $dto->context->requestId);
        $this->assertSame('api.start', $dto->context->routeName);
        $this->assertSame('127.0.0.1', $dto->context->ipAddress);
        $this->assertSame('test-agent', $dto->context->userAgent);
        $this->assertSame(500, $dto->durationMs);
        $this->assertSame(['foo' => 'bar', 'num' => 1], $dto->metadata);

        $this->assertSame('2023-01-01 10:00:00.123456', $dto->context->occurredAt->format('Y-m-d H:i:s.u'));
        $this->assertSame('UTC', $dto->context->occurredAt->getTimezone()->getName());
    }
}
