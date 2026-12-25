<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Support;

use Psr\Log\AbstractLogger;
use RuntimeException;
use Throwable;

/** Logger that fails for every report. */
class ThrowingLogger extends AbstractLogger
{
    public function __construct(private readonly Throwable $failure = new RuntimeException('Fallback logger failed')) {}

    /**
     * @param array<mixed> $context
     */
    public function log($level, string|\Stringable $message, array $context = []): void
    {
        throw $this->failure;
    }
}
