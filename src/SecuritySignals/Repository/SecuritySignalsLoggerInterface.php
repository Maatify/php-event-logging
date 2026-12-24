<?php

declare(strict_types=1);

namespace Maatify\EventLogging\SecuritySignals\Repository;

use Maatify\EventLogging\SecuritySignals\DTO\SecuritySignalRecordDTO;
use Maatify\EventLogging\SecuritySignals\Exception\SecuritySignalsStorageException;

/** Stores security signals. Implement it to use another storage. */
interface SecuritySignalsLoggerInterface
{
    /**
     * Stores one event. The recorder catches any failure and reports it.
     *
     * @throws SecuritySignalsStorageException When the event cannot be stored.
     */
    public function write(SecuritySignalRecordDTO $record): void;
}
