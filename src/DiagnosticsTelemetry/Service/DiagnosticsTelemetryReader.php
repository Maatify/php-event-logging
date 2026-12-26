<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DiagnosticsTelemetry\Service;

use DateTimeZone;
use Maatify\EventLogging\Common\Enum\TrendIntervalEnum;
use Maatify\EventLogging\DiagnosticsTelemetry\Criteria\DiagnosticsTelemetryAdminQueryRequestDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\Criteria\DiagnosticsTelemetryCursorDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\Criteria\DiagnosticsTelemetryQueryDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\DTO\DiagnosticsTelemetryAdminPageResultDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\DTO\DiagnosticsTelemetrySummaryDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\Repository\DiagnosticsTelemetryAdminQueryInterface;
use Maatify\EventLogging\DiagnosticsTelemetry\Repository\DiagnosticsTelemetryQueryInterface;
use Maatify\EventLogging\DiagnosticsTelemetry\Repository\DiagnosticsTelemetryReportInterface;

/**
 * Reads and counts stored diagnostics telemetry events.
 *
 * Use `paginate()` for screens, and `find()` or `read()` for large amounts of events. `summarize()` and `trend()`
 * count events for reports.
 */
final readonly class DiagnosticsTelemetryReader implements DiagnosticsTelemetryAdminQueryInterface, DiagnosticsTelemetryQueryInterface, DiagnosticsTelemetryReportInterface
{
    public function __construct(
        private DiagnosticsTelemetryAdminQueryInterface $pages,
        private DiagnosticsTelemetryQueryInterface $cursorReads,
        private DiagnosticsTelemetryReportInterface $reports,
    ) {}

    public function paginate(DiagnosticsTelemetryAdminQueryRequestDTO $request): DiagnosticsTelemetryAdminPageResultDTO
    {
        return $this->pages->paginate($request);
    }

    public function find(DiagnosticsTelemetryQueryDTO $query): array
    {
        return $this->cursorReads->find($query);
    }

    public function read(?DiagnosticsTelemetryCursorDTO $cursor = null, int $limit = 100): iterable
    {
        return $this->cursorReads->read($cursor, $limit);
    }

    public function summarize(DiagnosticsTelemetryAdminQueryRequestDTO $request, int $top = 10): DiagnosticsTelemetrySummaryDTO
    {
        return $this->reports->summarize($request, $top);
    }

    public function trend(DiagnosticsTelemetryAdminQueryRequestDTO $request, TrendIntervalEnum $interval, DateTimeZone $timeZone): array
    {
        return $this->reports->trend($request, $interval, $timeZone);
    }
}
