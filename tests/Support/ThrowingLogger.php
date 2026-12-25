<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Support;

use Error;
use Psr\Log\AbstractLogger;

class ThrowingLogger extends AbstractLogger
{
    /**
     * @param array<mixed> $context
     */
    public function log($level, string|\Stringable $message, array $context = []): void
    {
        throw new Error('Fallback logger failed');
    }
}
