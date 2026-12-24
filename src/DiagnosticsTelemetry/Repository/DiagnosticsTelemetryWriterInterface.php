<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DiagnosticsTelemetry\Repository;

use Maatify\EventLogging\DiagnosticsTelemetry\DTO\DiagnosticsTelemetryRecordDTO;
use Maatify\EventLogging\DiagnosticsTelemetry\Exception\DiagnosticsTelemetryStorageException;

/** Stores diagnostics telemetry events. Implement it to use another storage. */
interface DiagnosticsTelemetryWriterInterface
{
    /**
     * Stores one event. The recorder catches any failure and reports it.
     *
     * @throws DiagnosticsTelemetryStorageException When the event cannot be stored.
     */
    public function write(DiagnosticsTelemetryRecordDTO $dto): void;
}
