<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\ConsumerVerificationHarness;

use Psr\Log\AbstractLogger;

/** The host's fallback logger. */
final class HarnessLogger extends AbstractLogger
{
    public int $errors = 0;

    /** @param array<mixed> $context */
    public function log($level, string|\Stringable $message, array $context = []): void
    {
        $this->errors++;
    }
}
