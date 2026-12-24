<?php

declare(strict_types=1);

namespace Maatify\EventLogging\BehaviorTrace\Repository;

use Maatify\EventLogging\BehaviorTrace\DTO\BehaviorTraceEventDTO;
use Maatify\EventLogging\BehaviorTrace\Exception\BehaviorTraceStorageException;

/** Stores behavior trace events. Implement it to use another storage. */
interface BehaviorTraceWriterInterface
{
    /**
     * Stores one event. The recorder catches any failure and reports it.
     *
     * @throws BehaviorTraceStorageException When the event cannot be stored.
     */
    public function write(BehaviorTraceEventDTO $dto): void;
}
