<?php

declare(strict_types=1);

namespace Maatify\EventLogging\BehaviorTrace\Repository;

use Maatify\EventLogging\BehaviorTrace\DTO\BehaviorTraceEventDTO;

interface BehaviorTraceWriterInterface
{
    public function write(BehaviorTraceEventDTO $dto): void;
}
