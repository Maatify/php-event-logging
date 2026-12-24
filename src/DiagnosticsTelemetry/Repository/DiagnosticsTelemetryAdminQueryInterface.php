<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DiagnosticsTelemetry\Repository;

use Maatify\EventLogging\DiagnosticsTelemetry\DTO\DiagnosticsTelemetryAdminPageResultDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\Criteria\DiagnosticsTelemetryAdminQueryRequestDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\Exception\DiagnosticsTelemetryAdminQueryExecutionException;
use Maatify\EventLogging\DiagnosticsTelemetry\Exception\DiagnosticsTelemetryAdminQueryInvalidArgumentException;
use Maatify\EventLogging\DiagnosticsTelemetry\Exception\DiagnosticsTelemetryStorageException;

/**
 * Reads diagnostics telemetry events by page number, with totals. {@see DiagnosticsTelemetryQueryInterface} reads
 * them by cursor.
 */
interface DiagnosticsTelemetryAdminQueryInterface
{
    /**
     * Returns one page. Without matches it is an empty first page, and a page after the last one returns the first.
     *
     * Counts and events are separate reads. Call it inside your own transaction when they must agree. An exception
     * from the host policy is not translated.
     *
     * @throws DiagnosticsTelemetryStorageException When the database fails or a stored row is invalid.
     * @throws DiagnosticsTelemetryAdminQueryExecutionException When the pagination library rejects the query.
     */
    public function paginate(DiagnosticsTelemetryAdminQueryRequestDTO $request): DiagnosticsTelemetryAdminPageResultDTO;
}
