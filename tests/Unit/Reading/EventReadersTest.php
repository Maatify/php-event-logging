<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\Reading;

use DateTimeImmutable;
use DateTimeZone;
use Maatify\EventLogging\Adapter\EventLoggingBindings;
use Maatify\EventLogging\Common\Enum\TrendIntervalEnum;
use Maatify\EventLogging\Exception\EventLoggingExceptionInterface;
use Maatify\EventLogging\Facade\EventReadingProvider;
use Maatify\EventLogging\Factory\EventLoggingProviderFactory;
use Maatify\EventLogging\Tests\Support\FakePdo;
use PDO;
use PDOException;
use PDOStatement;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;

/** Checks the readers of all six domains and every way to build them. */
#[CoversClass(EventReadingProvider::class)]
#[CoversClass(EventLoggingProviderFactory::class)]
final class EventReadersTest extends TestCase
{
    /** Table that each domain reads. */
    private const array TABLES = [
        'AuthoritativeAudit' => 'maa_event_logging_authoritative_audit_log',
        'AuditTrail' => 'maa_event_logging_audit_trail',
        'SecuritySignals' => 'maa_event_logging_security_signals',
        'BehaviorTrace' => 'maa_event_logging_behavior_trace',
        'DiagnosticsTelemetry' => 'maa_event_logging_diagnostics_telemetry',
        'DeliveryOperations' => 'maa_event_logging_delivery_operations',
    ];

    /** Domains whose reader also counts events. */
    private const array REPORTS = ['AuthoritativeAudit', 'AuditTrail', 'SecuritySignals', 'BehaviorTrace', 'DiagnosticsTelemetry'];

    #[DataProvider('domains')]
    public function testAReaderPassesEachCallToItsInterfaceAndReturnsTheResult(string $domain): void
    {
        $request = self::create("$domain\\Criteria\\{$domain}AdminQueryRequestDTO");
        $query = self::create("$domain\\Criteria\\{$domain}QueryDTO");
        $cursor = self::create("$domain\\Criteria\\{$domain}CursorDTO", new DateTimeImmutable(), 7);
        $page = (new ReflectionClass(self::type("$domain\\DTO\\{$domain}AdminPageResultDTO")))->newInstanceWithoutConstructor();
        $found = [new RuntimeException('found')];
        $read = [new RuntimeException('read')];

        $pages = $this->createMock(self::type("$domain\\Repository\\{$domain}AdminQueryInterface"));
        $pages->expects($this->once())->method('paginate')->with($this->identicalTo($request))->willReturn($page);
        $cursorReads = $this->createMock(self::type("$domain\\Repository\\{$domain}QueryInterface"));
        $cursorReads->expects($this->once())->method('find')->with($this->identicalTo($query))->willReturn($found);
        $calls = [];
        $cursorReads->expects($this->exactly(2))->method('read')->willReturnCallback(static function (mixed ...$arguments) use (&$calls, $read): array {
            $calls[] = $arguments;

            return $read;
        });

        $reports = in_array($domain, self::REPORTS, true) ? [$this->createStub(self::type("$domain\\Repository\\{$domain}ReportInterface"))] : [];
        $reader = self::create("$domain\\Service\\{$domain}Reader", $pages, $cursorReads, ...$reports);

        $this->assertInstanceOf(self::type("$domain\\Repository\\{$domain}AdminQueryInterface"), $reader);
        $this->assertInstanceOf(self::type("$domain\\Repository\\{$domain}QueryInterface"), $reader);
        $this->assertSame($page, self::call($reader, 'paginate', $request));
        $this->assertSame($found, self::call($reader, 'find', $query));
        $this->assertSame($read, self::call($reader, 'read', $cursor, 5));
        $this->assertSame($read, self::call($reader, 'read'));
        $this->assertSame([[$cursor, 5], [null, 100]], $calls);
    }

    #[DataProvider('reportDomains')]
    public function testAReaderPassesEachReportToItsInterfaceAndReturnsTheResult(string $domain): void
    {
        $request = self::create("$domain\\Criteria\\{$domain}AdminQueryRequestDTO");
        $zone = new DateTimeZone('Africa/Cairo');
        $summary = (new ReflectionClass(self::type("$domain\\DTO\\{$domain}SummaryDTO")))->newInstanceWithoutConstructor();
        $trend = [new RuntimeException('trend')];
        $interface = self::type("$domain\\Repository\\{$domain}ReportInterface");

        $reports = $this->createMock($interface);
        $calls = [];
        $reports->expects($this->exactly(2))->method('summarize')->willReturnCallback(static function (mixed ...$arguments) use (&$calls, $summary): object {
            $calls[] = $arguments;

            return $summary;
        });
        $reports->expects($this->once())->method('trend')->with($this->identicalTo($request), TrendIntervalEnum::WEEK, $this->identicalTo($zone))->willReturn($trend);

        // The container gives the replaced interface to the reader and to the provider.
        $container = self::container(new FakePdo(), [$interface => $reports]);
        $reader = $container->get(self::type("$domain\\Service\\{$domain}Reader"));
        $fromProvider = self::call($container->get(EventReadingProvider::class), lcfirst($domain));
        $this->assertIsObject($fromProvider);

        $this->assertInstanceOf($interface, $reader);
        $this->assertSame($summary, self::call($reader, 'summarize', $request, 3));
        $this->assertSame($summary, self::call($fromProvider, 'summarize', $request));
        $this->assertSame([[$request, 3], [$request, 10]], $calls);
        $this->assertSame($trend, self::call($reader, 'trend', $request, TrendIntervalEnum::WEEK, $zone));
    }

    #[DataProvider('entryPoints')]
    public function testEveryEntryPointReadsTheTableOfItsDomainOnTheGivenConnection(string $domain, string $entryPoint): void
    {
        $arguments = [
            'paginate' => [self::create("$domain\\Criteria\\{$domain}AdminQueryRequestDTO")],
            'find' => [self::create("$domain\\Criteria\\{$domain}QueryDTO")],
            'read' => [],
        ];
        if (in_array($domain, self::REPORTS, true)) {
            $day = new DateTimeImmutable('2025-01-01');
            $request = (new ReflectionClass(self::type("$domain\\Criteria\\{$domain}AdminQueryRequestDTO")))->newInstanceArgs(['after' => $day, 'before' => $day]);
            $arguments += ['summarize' => [$request], 'trend' => [$request, TrendIntervalEnum::DAY, new DateTimeZone('UTC')]];
        }

        foreach ($arguments as $method => $values) {
            $pdo = new class extends PDO {
                /** @var list<string> */
                public array $queries = [];

                public function __construct() {}

                /** @param array<mixed> $options */
                public function prepare(string $query, array $options = []): PDOStatement|false
                {
                    $this->queries[] = $query;

                    throw new PDOException('No database');
                }
            };
            $reader = self::reader($domain, $entryPoint, $pdo);

            // read() must return before it runs its query, so this call is outside the try block.
            $events = $method === 'read' ? self::call($reader, 'read') : null;
            $this->assertSame([], $pdo->queries);

            $caught = null;
            try {
                if ($method === 'read') {
                    $this->assertIsIterable($events);
                    foreach ($events as $event) {
                        $this->fail('There is no event.');
                    }
                } else {
                    self::call($reader, $method, ...$values);
                }
            } catch (EventLoggingExceptionInterface $caught) {
            }

            $this->assertInstanceOf(self::type("$domain\\Exception\\{$domain}StorageException"), $caught);
            $this->assertMatchesRegularExpression('/^(?!.*;).*\bFROM\s+`?' . self::TABLES[$domain] . '`?(\s|$)/s', implode(';', $pdo->queries));
        }
    }

    #[DataProvider('domains')]
    public function testAnInterfaceThatTheHostReplacesReachesTheReaderAndTheProvider(string $domain): void
    {
        $request = self::create("$domain\\Criteria\\{$domain}AdminQueryRequestDTO");
        $query = self::create("$domain\\Criteria\\{$domain}QueryDTO");
        $page = (new ReflectionClass(self::type("$domain\\DTO\\{$domain}AdminPageResultDTO")))->newInstanceWithoutConstructor();
        $found = [new RuntimeException('found')];
        $pages = $this->createMock(self::type("$domain\\Repository\\{$domain}AdminQueryInterface"));
        $pages->expects($this->exactly(2))->method('paginate')->willReturn($page);
        $cursorReads = $this->createMock(self::type("$domain\\Repository\\{$domain}QueryInterface"));
        $cursorReads->expects($this->exactly(2))->method('find')->willReturn($found);
        $container = self::container(new FakePdo(), [
            self::type("$domain\\Repository\\{$domain}AdminQueryInterface") => $pages,
            self::type("$domain\\Repository\\{$domain}QueryInterface") => $cursorReads,
        ]);

        $fromProvider = self::call($container->get(EventReadingProvider::class), lcfirst($domain));
        $this->assertIsObject($fromProvider);
        foreach ([$container->get(self::type("$domain\\Service\\{$domain}Reader")), $fromProvider] as $reader) {
            $this->assertSame($page, self::call($reader, 'paginate', $request));
            $this->assertSame($found, self::call($reader, 'find', $query));
        }
    }

    public function testAReaderThatTheHostReplacesReachesTheProvider(): void
    {
        $readers = [];
        foreach (array_keys(self::TABLES) as $domain) {
            $type = self::type("$domain\\Service\\{$domain}Reader");
            $readers[$type] = (new ReflectionClass($type))->newInstanceWithoutConstructor();
        }
        $provider = self::container(new FakePdo(), $readers)->get(EventReadingProvider::class);

        foreach (array_keys(self::TABLES) as $domain) {
            $this->assertSame($readers[self::type("$domain\\Service\\{$domain}Reader")], self::call($provider, lcfirst($domain)));
        }
    }

    public function testTheReadingProviderHasOnlyTheSixAccessors(): void
    {
        $methods = array_filter(
            (new ReflectionClass(EventReadingProvider::class))->getMethods(ReflectionMethod::IS_PUBLIC),
            static fn(ReflectionMethod $method): bool => ! $method->isConstructor(),
        );

        $this->assertSame(
            array_map(static fn(string $domain): string => lcfirst($domain) . ": Maatify\\EventLogging\\$domain\\Service\\{$domain}Reader", array_keys(self::TABLES)),
            array_values(array_map(static fn(ReflectionMethod $method): string => $method->getName() . ': ' . $method->getReturnType(), $methods)),
        );
    }

    /** @return iterable<string, array{string}> */
    public static function domains(): iterable
    {
        foreach (array_keys(self::TABLES) as $domain) {
            yield $domain => [$domain];
        }
    }

    /** @return iterable<string, array{string}> */
    public static function reportDomains(): iterable
    {
        foreach (self::REPORTS as $domain) {
            yield $domain => [$domain];
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function entryPoints(): iterable
    {
        foreach (array_keys(self::TABLES) as $domain) {
            foreach (['domain factory', 'provider', 'binding of the provider', 'reader binding', 'interface bindings'] as $entryPoint) {
                yield "$domain, $entryPoint" => [$domain, $entryPoint];
            }
        }
    }

    private static function reader(string $domain, string $entryPoint, PDO $pdo): object
    {
        $container = self::container($pdo);
        $reader = match ($entryPoint) {
            'domain factory' => (new ReflectionMethod(self::type("$domain\\Factory\\{$domain}Factory"), 'createReader'))->invoke(null, $pdo),
            'binding of the provider' => self::call($container->get(EventReadingProvider::class), lcfirst($domain)),
            'provider' => self::call(EventLoggingProviderFactory::createReader($pdo), lcfirst($domain)),
            'reader binding' => $container->get(self::type("$domain\\Service\\{$domain}Reader")),
            default => self::create(
                "$domain\\Service\\{$domain}Reader",
                $container->get(self::type("$domain\\Repository\\{$domain}AdminQueryInterface")),
                $container->get(self::type("$domain\\Repository\\{$domain}QueryInterface")),
                ...(in_array($domain, self::REPORTS, true) ? [$container->get(self::type("$domain\\Repository\\{$domain}ReportInterface"))] : []),
            ),
        };
        self::assertIsObject($reader);
        self::assertInstanceOf(self::type("$domain\\Service\\{$domain}Reader"), $reader);

        return $reader;
    }

    /** @param array<string, object> $entries Entries that the host replaces. */
    private static function container(PDO $pdo, array $entries = []): ReadersContainer
    {
        return new ReadersContainer([...$entries, PDO::class => $pdo]);
    }

    private static function call(object $object, string $method, mixed ...$arguments): mixed
    {
        return (new ReflectionMethod($object, $method))->invoke($object, ...$arguments);
    }

    private static function create(string $class, mixed ...$arguments): object
    {
        return (new ReflectionClass(self::type($class)))->newInstance(...$arguments);
    }

    /** @return class-string */
    private static function type(string $name): string
    {
        $type = "Maatify\\EventLogging\\$name";
        self::assertTrue(class_exists($type) || interface_exists($type), $type);

        return $type;
    }
}

/** Container of a host that uses the package definitions and can replace any of them. */
final class ReadersContainer
{
    /** @param array<string, object> $entries */
    public function __construct(private readonly array $entries) {}

    public function get(string $id): object
    {
        return $this->entries[$id] ?? EventLoggingBindings::definitions()[$id]($this);
    }
}
