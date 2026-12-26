<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\DiagnosticsTelemetry\DTO;

use DateTimeImmutable;
use Maatify\EventLogging\DiagnosticsTelemetry\DTO\DiagnosticsTelemetryViewDTO;
use PHPUnit\Framework\TestCase;

final class DiagnosticsTelemetryViewDTOTest extends TestCase
{
    public function testItSerializesFlatWithIsoDates(): void
    {
        $dto = new DiagnosticsTelemetryViewDTO(
            id: 7,
            eventId: 'evt-1',
            eventKey: 'API_CALL',
            severity: 'notice',
            actorType: 'partner',
            actorId: '123',
            correlationId: 'corr',
            requestId: 'req',
            routeName: 'route',
            ipAddress: '127.0.0.1',
            userAgent: 'Mozilla',
            durationMs: 150,
            metadata: ['foo' => 'bar'],
            occurredAt: new DateTimeImmutable('2023-01-01T12:00:00.123456+02:00'),
        );

        $this->assertSame([
            'id' => 7,
            'eventId' => 'evt-1',
            'eventKey' => 'API_CALL',
            'severity' => 'notice',
            'actorType' => 'partner',
            'actorId' => '123',
            'correlationId' => 'corr',
            'requestId' => 'req',
            'routeName' => 'route',
            'ipAddress' => '127.0.0.1',
            'userAgent' => 'Mozilla',
            'durationMs' => 150,
            'metadata' => ['foo' => 'bar'],
            'occurredAt' => '2023-01-01T12:00:00.123456+02:00',
        ], $dto->jsonSerialize());
    }

    public function testMissingOptionalValuesStayNullAndKeepTheirKeys(): void
    {
        $dto = new DiagnosticsTelemetryViewDTO(
            id: 7,
            eventId: 'evt-1',
            eventKey: 'API_CALL',
            severity: 'notice',
            actorType: 'partner',
            actorId: null,
            correlationId: null,
            requestId: null,
            routeName: null,
            ipAddress: null,
            userAgent: null,
            durationMs: null,
            metadata: null,
            occurredAt: new DateTimeImmutable('2023-01-01T12:00:00.123456+02:00'),
        );

        $this->assertSame([
            'id' => 7,
            'eventId' => 'evt-1',
            'eventKey' => 'API_CALL',
            'severity' => 'notice',
            'actorType' => 'partner',
            'actorId' => null,
            'correlationId' => null,
            'requestId' => null,
            'routeName' => null,
            'ipAddress' => null,
            'userAgent' => null,
            'durationMs' => null,
            'metadata' => null,
            'occurredAt' => '2023-01-01T12:00:00.123456+02:00',
        ], $dto->jsonSerialize());
    }
}
