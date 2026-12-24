<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Common;

use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reports fail-open recorder problems without letting the fallback logger affect recording.
 *
 * @internal
 */
final readonly class FailOpenReporter
{
    public function __construct(private ?LoggerInterface $logger)
    {
    }

    /**
     * Reports degraded data. The event is still recorded when the logger itself fails.
     *
     * @param array<string, mixed> $context
     */
    public function warning(string $message, array $context = []): void
    {
        try {
            $this->logger?->warning($message, $context);
        } catch (Throwable) {
            // A failing fallback logger must not drop the event or reach the caller.
        }
    }

    /**
     * Reports an event that could not be recorded.
     *
     * @param array<string, mixed> $context
     */
    public function error(string $message, array $context = []): void
    {
        try {
            $this->logger?->error($message, $context);
        } catch (Throwable) {
            // A failing fallback logger must not reach the caller.
        }
    }
}
