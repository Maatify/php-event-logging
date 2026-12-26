<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DiagnosticsTelemetry\Service;

use Maatify\EventLogging\DiagnosticsTelemetry\Criteria\DiagnosticsTelemetryAdminQueryRequestDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\Criteria\DiagnosticsTelemetryCursorDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\Criteria\DiagnosticsTelemetryQueryDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\DTO\DiagnosticsTelemetryAdminPageResultDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\Repository\DiagnosticsTelemetryAdminQueryInterface;
use Maatify\EventLogging\DiagnosticsTelemetry\Repository\DiagnosticsTelemetryQueryInterface;

/**
 * Reads stored diagnostics telemetry events.
 *
 * Use `paginate()` for screens, and `find()` or `read()` for large amounts of events.
 */
final readonly class DiagnosticsTelemetryReader implements DiagnosticsTelemetryAdminQueryInterface, DiagnosticsTelemetryQueryInterface
{
    public function __construct(
        private DiagnosticsTelemetryAdminQueryInterface $pages,
        private DiagnosticsTelemetryQueryInterface $cursorReads,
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
}
