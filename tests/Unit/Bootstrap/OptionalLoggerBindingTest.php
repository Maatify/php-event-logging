<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\Bootstrap;

use Maatify\EventLogging\Bootstrap\EventLoggingBindings;
use Maatify\EventLogging\Provider\EventLoggingProvider;
use Maatify\EventLogging\Tests\Support\FakePdo;
use Maatify\EventLogging\Tests\Support\FixedClock;
use Maatify\SharedCommon\Contracts\ClockInterface;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(EventLoggingBindings::class)]
final class OptionalLoggerBindingTest extends TestCase
{
    public function testTheLoggerIsOptional(): void
    {
        $provider = EventLoggingBindings::definitions()[EventLoggingProvider::class]($this->container(false));

        $this->assertInstanceOf(EventLoggingProvider::class, $provider);
    }

    public function testAFailureToBuildARegisteredLoggerIsNotHidden(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Logger is misconfigured');

        EventLoggingBindings::definitions()[EventLoggingProvider::class]($this->container(true));
    }

    private function container(bool $hasLogger): object
    {
        return new class ($hasLogger) {
            public function __construct(private readonly bool $hasLogger)
            {
            }

            public function has(string $id): bool
            {
                return $id !== LoggerInterface::class || $this->hasLogger;
            }

            public function get(string $id): object
            {
                return match ($id) {
                    PDO::class => new FakePdo(),
                    ClockInterface::class => new FixedClock(),
                    default => throw new RuntimeException('Logger is misconfigured'),
                };
            }
        };
    }
}
