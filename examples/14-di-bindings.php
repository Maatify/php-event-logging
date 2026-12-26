<?php

/**
 * Example 14: Using Optional DI Bindings
 *
 * This example illustrates how a host application can use the optional
 * `EventLoggingBindings::definitions()` helper to configure a DI container.
 *
 * Requirements:
 * - The host application must use a DI container capable of taking an array of
 *   callable definitions (e.g., PHP-DI).
 * - The host container must provide bindings for:
 *   - PDO::class
 *   - Maatify\SharedCommon\Contracts\ClockInterface::class
 *   - (Optional) Psr\Log\LoggerInterface::class
 *
 * Note: This package does NOT depend on PHP-DI or any specific framework. The bindings
 * are pure PHP callables.
 *
 * The optional PSR-3 LoggerInterface is used ONLY as a fallback for fail-open domains.
 * The `AuthoritativeAudit` domain is fail-closed and will never use the fallback logger.
 *
 * @see \Maatify\EventLogging\Adapter\EventLoggingBindings
 */

declare(strict_types=1);

require_once __DIR__ . '/00-bootstrap.php';

use Maatify\EventLogging\AuditTrail\Service\AuditTrailReader;
use Maatify\EventLogging\AuthoritativeAudit\Service\AuthoritativeAuditRecorder;
use Maatify\EventLogging\BehaviorTrace\Service\BehaviorTraceRecorder;
use Maatify\EventLogging\Adapter\EventLoggingBindings;
use Maatify\SharedCommon\Contracts\ClockInterface;
use Psr\Log\LoggerInterface;

/** A minimal container, for illustration only. A real host uses its own, such as PHP-DI. */
final class ExampleContainer
{
    /** @var array<string, object> */
    private array $instances = [];

    /** @param array<string, callable(self): object> $definitions */
    public function __construct(private readonly array $definitions) {}

    public function get(string $id): object
    {
        return $this->instances[$id] ??= ($this->definitions[$id] ?? throw new LogicException("No definition for $id"))($this);
    }

    public function has(string $id): bool
    {
        return isset($this->definitions[$id]);
    }
}

// 1. The host defines its own dependencies and merges the package definitions into them.
$container = new ExampleContainer([
    PDO::class => static fn(): PDO => example_pdo(),
    ClockInterface::class => static fn(): ClockInterface => example_clock(),
    LoggerInterface::class => static fn(): LoggerInterface => example_logger(), // Optional
    ...EventLoggingBindings::definitions(),
]);

// 2. AuthoritativeAudit is fail-closed and never receives the fallback logger.
echo 'Resolved ' . get_class($container->get(AuthoritativeAuditRecorder::class)) . "\n";

// 3. BehaviorTrace is fail-open and reports storage failures to the fallback logger above.
echo 'Resolved ' . get_class($container->get(BehaviorTraceRecorder::class)) . "\n";

// 4. The readers and the provider that holds them are defined too.
echo 'Resolved ' . get_class($container->get(AuditTrailReader::class)) . "\n";
