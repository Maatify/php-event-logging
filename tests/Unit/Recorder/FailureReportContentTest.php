<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\Recorder;

use Error;
use JsonSerializable;
use Maatify\EventLogging\AuditTrail\Exception\AuditTrailStorageException;
use Maatify\EventLogging\Common\FailOpenReporter;
use Maatify\EventLogging\Tests\Support\FixedClock;
use Maatify\EventLogging\Tests\Support\RecordedEvents;
use Maatify\EventLogging\Tests\Support\SpyLogger;
use Maatify\SharedCommon\Contracts\ClockInterface;
use Monolog\Formatter\JsonFormatter;
use Monolog\Formatter\LineFormatter;
use Monolog\Handler\StreamHandler;
use Monolog\Logger;
use PDOException;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionProperty;
use RuntimeException;
use Throwable;

/**
 * What a failure report tells the fallback logger: enough to find the cause, and no text of the exception.
 *
 * @phpstan-import-type Event from RecordedEvents
 */
#[CoversNothing]
final class FailureReportContentTest extends TestCase
{
    private const string SECRET = 'S3cret-Value';

    /** @param Event $event */
    #[DataProvider('failOpenDomains')]
    public function testFormattedLogOutputContainsNoTextOfTheFailure(array $event): void
    {
        $failure = $this->storageFailure(self::SECRET);
        $value = $this->createStub(JsonSerializable::class);
        $value->method('jsonSerialize')->willThrowException($failure);
        $clock = $this->createStub(ClockInterface::class);
        $clock->method('now')->willThrowException($failure);
        $given = [...RecordedEvents::variants($event)['every field']['given'], 'metadata' => ['note' => self::SECRET]];
        $working = $this->createStub($event['writer']);
        $failing = $this->createStub($event['writer']);
        $failing->method('write')->willThrowException($failure);

        foreach ([new LineFormatter(includeStacktraces: true), new JsonFormatter(includeStacktraces: true)] as $formatter) {
            $stream = fopen('php://memory', 'w+');
            $this->assertIsResource($stream);
            $logger = new Logger('events', [(new StreamHandler($stream))->setFormatter($formatter)]);

            foreach (['record', 'recordCommand'] as $method) {
                $this->call($event, $failing, new FixedClock(), $logger, $method, $given);
                $this->call($event, $working, $clock, $logger, $method, $given);
                $this->call($event, $working, new FixedClock(), $logger, $method, [...$given, 'metadata' => ['value' => $value]]);
            }

            $output = (string) stream_get_contents($stream, offset: 0);
            $this->assertStringNotContainsString(self::SECRET, $output);
            $this->assertStringNotContainsString('Duplicate entry', $output);
            $this->assertStringNotContainsString(basename(__FILE__), $output);
            // A lost event, a failing clock and dropped metadata, through both methods.
            $this->assertSame(6, substr_count($output, '"exception_class"'));
            $this->assertSame(6, substr_count($output, '"sqlstate":"23000"'));
            $this->assertSame(6, substr_count($output, '"driver_code":1062'));
        }
    }

    /** @param array<string, mixed> $expected */
    #[DataProvider('describedFailures')]
    public function testAFailureIsDescribedByClassAndCodes(Throwable $failure, array $expected): void
    {
        $logger = new SpyLogger();
        $reporter = new FailOpenReporter($logger);

        $reporter->error('Lost', $failure, ['event_key' => 'view']);
        $reporter->warning('Degraded', ['event_key' => 'view'], $failure);

        $this->assertSame([
            ['level' => 'error', 'message' => 'Lost', 'context' => ['event_key' => 'view', ...$expected]],
            ['level' => 'warning', 'message' => 'Degraded', 'context' => ['event_key' => 'view', ...$expected]],
        ], $logger->logs);
    }

    /** @return iterable<string, array{Throwable, array<string, mixed>}> */
    public static function describedFailures(): iterable
    {
        yield 'plain exception' => [
            new RuntimeException(self::SECRET, 7),
            ['exception_class' => RuntimeException::class, 'exception_code' => 7],
        ];
        yield 'error' => [
            new Error(self::SECRET),
            ['exception_class' => Error::class, 'exception_code' => 0],
        ];
        yield 'database failure behind a storage exception' => [
            new AuditTrailStorageException(self::SECRET, 0, self::pdoException(['23000', 1062, self::SECRET])),
            ['exception_class' => AuditTrailStorageException::class, 'exception_code' => 0, 'sqlstate' => '23000', 'driver_code' => 1062],
        ];
        yield 'database failure deeper in the chain' => [
            new RuntimeException(self::SECRET, 1, new RuntimeException(self::SECRET, 2, self::pdoException(['HY000', 2006, self::SECRET]))),
            ['exception_class' => RuntimeException::class, 'exception_code' => 1, 'sqlstate' => 'HY000', 'driver_code' => 2006],
        ];
        yield 'SQLSTATE only in the code' => [
            self::pdoException(null, '42S02'),
            ['exception_class' => PDOException::class, 'sqlstate' => '42S02'],
        ];
        yield 'text in the places of the codes' => [
            self::pdoException([self::SECRET, self::SECRET, self::SECRET], self::SECRET),
            ['exception_class' => PDOException::class],
        ];
        yield 'SQLSTATE followed by a newline' => [
            self::pdoException(["23000\n", null, null], "23000\n"),
            ['exception_class' => PDOException::class],
        ];
        yield 'text as the code of another exception' => [
            new class (self::SECRET) extends RuntimeException {
                public function __construct(string $code)
                {
                    parent::__construct($code);
                    $this->code = $code;
                }
            },
            // The class name of an anonymous class continues with a null byte and its file.
            ['exception_class' => 'RuntimeException@anonymous'],
        ];
    }

    /**
     * PHP lets a subclass of `PDOException` run its own code whenever `errorInfo` is read.
     *
     * @param Event $event
     */
    #[DataProvider('failOpenDomains')]
    public function testCodeThatRunsWhenAFailureIsReadCannotHideOrChangeTheReport(array $event): void
    {
        $unreadable = new class (self::SECRET) extends PDOException {
            /** @var array<mixed>|null */
            public ?array $errorInfo = null {
                get => $this->errorInfo ?? throw new RuntimeException('Hook failed');
            }
        };
        $changing = new class (self::SECRET) extends PDOException {
            private int $reads = 0;

            /** @var array<mixed>|null */
            public ?array $errorInfo = ['23000', 1062, ''] {
                get => ++$this->reads === 1 ? $this->errorInfo : ['Text', 'Text', 'Text'];
            }
        };
        $given = RecordedEvents::variants($event)['every field']['given'];

        foreach ([[$unreadable, []], [$changing, ['sqlstate' => '23000', 'driver_code' => 1062]]] as [$failure, $codes]) {
            $writer = $this->createStub($event['writer']);
            $writer->method('write')->willThrowException($failure);
            $logger = new SpyLogger();

            $this->call($event, $writer, new FixedClock(), $logger, 'record', $given);

            $this->assertCount(1, $logger->logs);
            $this->assertSame(
                ['exception_class' => 'PDOException@anonymous', 'exception_code' => 0, ...$codes],
                array_diff_key($logger->logs[0]['context'], ['event_key' => 1, 'signal_type' => 1, 'action' => 1, 'request_id' => 1, 'correlation_id' => 1]),
            );
        }
    }

    /** @return iterable<string, array{Event}> */
    public static function failOpenDomains(): iterable
    {
        foreach (RecordedEvents::failOpen() as $domain => $event) {
            yield $domain => [$event];
        }
    }

    /** @param array<mixed>|null $errorInfo */
    private static function pdoException(?array $errorInfo, int|string $code = 0): PDOException
    {
        $exception = new PDOException(self::SECRET);
        $exception->errorInfo = $errorInfo;
        // PDO itself sets a text as the code.
        (new ReflectionProperty(PDOException::class, 'code'))->setValue($exception, $code);

        return $exception;
    }

    private function storageFailure(string $text): Throwable
    {
        $database = new PDOException("Duplicate entry '$text' for key");
        $database->errorInfo = ['23000', 1062, "Duplicate entry '$text' for key"];

        return new RuntimeException("Failed: $text", 0, $database);
    }

    /**
     * @param Event $event
     * @param array<string, mixed> $arguments
     */
    private function call(array $event, object $writer, ClockInterface $clock, LoggerInterface $logger, string $method, array $arguments): void
    {
        $record = [new $event['recorder']($writer, $clock, $logger), $method];
        $this->assertIsCallable($record);
        $method === 'record' ? $record(...$arguments) : $record(new $event['command'](...$arguments));
    }
}
