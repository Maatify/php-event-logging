<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\DiagnosticsTelemetry\DTO;

use Maatify\EventLogging\DiagnosticsTelemetry\DTO\DiagnosticsTelemetryEventKeyCountDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\DTO\DiagnosticsTelemetrySummaryDTO;
use Maatify\EventLogging\Common\DTO\ValueCountDTO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DiagnosticsTelemetrySummaryDTO::class)]
#[CoversClass(DiagnosticsTelemetryEventKeyCountDTO::class)]
final class DiagnosticsTelemetrySummaryDTOTest extends TestCase
{
    public function testItIsSerializedUnderTheNamesOfItsProperties(): void
    {
        $summary = new DiagnosticsTelemetrySummaryDTO(5, 2, [new DiagnosticsTelemetryEventKeyCountDTO('http.request', 4, 12, 30), new DiagnosticsTelemetryEventKeyCountDTO('cache.miss', 1, null, null)], [new ValueCountDTO('WARNING', 5)], [new ValueCountDTO('orders.show', 1)]);

        $this->assertSame(
            '{"events":5,"actors":2,"topEventKeys":[{"value":"http.request","events":4,"averageDurationMs":12,"longestDurationMs":30},'
            . '{"value":"cache.miss","events":1,"averageDurationMs":null,"longestDurationMs":null}],"topSeverities":[{"value":"WARNING","events":5}],'
            . '"topRouteNames":[{"value":"orders.show","events":1}]}',
            json_encode($summary, JSON_THROW_ON_ERROR),
        );
    }
}
