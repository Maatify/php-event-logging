<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\DiagnosticsTelemetry\Criteria;

use DateTimeImmutable;
use Maatify\EventLogging\DiagnosticsTelemetry\Criteria\DiagnosticsTelemetryQueryDTO;
use PHPUnit\Framework\TestCase;

class DiagnosticsTelemetryQueryDTOTest extends TestCase
{
    public function testDefaultValues(): void
    {
        $dto = new DiagnosticsTelemetryQueryDTO();

        $this->assertNull($dto->actorType);
        $this->assertSame(50, $dto->limit);

        $expected = [
            'after' => null,
            'before' => null,
            'actorType' => null,
            'actorId' => null,
            'eventKey' => null,
            'severity' => null,
            'requestId' => null,
            'correlationId' => null,
            'cursorOccurredAt' => null,
            'cursorId' => null,
            'limit' => 50,
        ];

        $this->assertSame($expected, $dto->jsonSerialize());
    }

    public function testFullyPopulated(): void
    {
        $after = new DateTimeImmutable('2023-01-01T00:00:00+00:00');
        $dto = new DiagnosticsTelemetryQueryDTO(
            after: $after,
            actorType: 'SYSTEM',
            actorId: 1,
            eventKey: 'API',
            severity: 'ERROR',
            requestId: 'req',
            correlationId: 'corr',
            limit: 100,
        );

        $expected = [
            'after' => $after->format("Y-m-d\\TH:i:s.uP"),
            'before' => null,
            'actorType' => 'SYSTEM',
            'actorId' => '1',
            'eventKey' => 'API',
            'severity' => 'ERROR',
            'requestId' => 'req',
            'correlationId' => 'corr',
            'cursorOccurredAt' => null,
            'cursorId' => null,
            'limit' => 100,
        ];

        $this->assertSame($expected, $dto->jsonSerialize());
    }
}
