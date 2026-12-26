<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\Reading;

use DateTimeImmutable;
use Maatify\EventLogging\Adapter\EventLoggingBindings;
use Maatify\EventLogging\Exception\EventLoggingExceptionInterface;
use Maatify\EventLogging\Facade\EventReadingProvider;
use Maatify\EventLogging\Factory\EventLoggingProviderFactory;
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

        $reader = self::create("$domain\\Service\\{$domain}Reader", $pages, $cursorReads);

        $this->assertInstanceOf(self::type("$domain\\Repository\\{$domain}AdminQueryInterface"), $reader);
        $this->assertInstanceOf(self::type("$domain\\Repository\\{$domain}QueryInterface"), $reader);
        $this->assertSame($page, self::call($reader, 'paginate', $request));
        $this->assertSame($found, self::call($reader, 'find', $query));
        $this->assertSame($read, self::call($reader, 'read', $cursor, 5));
        $this->assertSame($read, self::call($reader, 'read'));
        $this->assertSame([[$cursor, 5], [null, 100]], $calls);
    }

    #[DataProvider('entryPoints')]
    public function testEveryEntryPointReadsTheTableOfItsDomainOnTheGivenConnection(string $domain, string $entryPoint): void
    {
        $arguments = [
            'paginate' => [self::create("$domain\\Criteria\\{$domain}AdminQueryRequestDTO")],
            'find' => [self::create("$domain\\Criteria\\{$domain}QueryDTO")],
            'read' => [],
        ];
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
            $this->assertSame([], $pdo->queries);

            $caught = null;
            try {
                $result = self::call($reader, $method, ...$values);
                $this->assertSame('read', $method);
                $this->assertSame([], $pdo->queries, 'The query ran before the first event was requested.');
                $this->assertIsIterable($result);
                foreach ($result as $event) {
                    $this->fail('There is no event.');
                }
            } catch (EventLoggingExceptionInterface $caught) {
            }

            $this->assertInstanceOf(self::type("$domain\\Exception\\{$domain}StorageException"), $caught);
            $this->assertMatchesRegularExpression('/^(?!.*;).*\bFROM\s+`?' . self::TABLES[$domain] . '`?(\s|$)/s', implode(';', $pdo->queries));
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

    /** @return iterable<string, array{string, string}> */
    public static function entryPoints(): iterable
    {
        foreach (array_keys(self::TABLES) as $domain) {
            foreach (['domain factory', 'provider', 'reader binding', 'interface bindings'] as $entryPoint) {
                yield "$domain, $entryPoint" => [$domain, $entryPoint];
            }
        }
    }

    private static function reader(string $domain, string $entryPoint, PDO $pdo): object
    {
        $container = new class ($pdo) {
            public function __construct(private readonly PDO $pdo) {}

            public function get(string $id): object
            {
                return $id === PDO::class ? $this->pdo : EventLoggingBindings::definitions()[$id]($this);
            }
        };
        $reader = match ($entryPoint) {
            'domain factory' => (new ReflectionMethod(self::type("$domain\\Factory\\{$domain}Factory"), 'createReader'))->invoke(null, $pdo),
            'provider' => self::call(EventLoggingProviderFactory::createReader($pdo), lcfirst($domain)),
            'reader binding' => $container->get(self::type("$domain\\Service\\{$domain}Reader")),
            default => self::create(
                "$domain\\Service\\{$domain}Reader",
                $container->get(self::type("$domain\\Repository\\{$domain}AdminQueryInterface")),
                $container->get(self::type("$domain\\Repository\\{$domain}QueryInterface")),
            ),
        };
        self::assertIsObject($reader);
        self::assertInstanceOf(self::type("$domain\\Service\\{$domain}Reader"), $reader);

        return $reader;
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
