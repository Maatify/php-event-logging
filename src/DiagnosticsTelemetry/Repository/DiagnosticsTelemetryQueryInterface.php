<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DiagnosticsTelemetry\Repository;

use Maatify\EventLogging\DiagnosticsTelemetry\Criteria\DiagnosticsTelemetryCursorDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\DTO\DiagnosticsTelemetryEventDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\Criteria\DiagnosticsTelemetryQueryDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\Exception\DiagnosticsTelemetryStorageException;

/** Reads diagnostics telemetry events by cursor. */
interface DiagnosticsTelemetryQueryInterface
{
    /**
     * Returns the matching events, newest first, up to the limit of the query. An exception from the host policy
     * reaches the caller unchanged.
     *
     * @return array<DiagnosticsTelemetryEventDTO>
     * @throws DiagnosticsTelemetryStorageException When the database fails or a stored row is invalid.
     */
    public function find(DiagnosticsTelemetryQueryDTO $query): array;

    /**
     * Reads events oldest first, starting after the cursor. Null starts at the oldest event.
     *
     * The query runs while the result is iterated, so a failure also appears there. An exception from the host policy
     * reaches the caller unchanged.
     *
     * @return iterable<DiagnosticsTelemetryEventDTO>
     * @throws DiagnosticsTelemetryStorageException When the database fails or a stored row is invalid.
     */
    public function read(?DiagnosticsTelemetryCursorDTO $cursor, int $limit = 100): iterable;
}
