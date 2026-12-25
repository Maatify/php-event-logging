<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\Reading;

use Maatify\PhpPersistence\Pagination\Exception\InvalidPaginationConfigurationException;
use Maatify\PhpPersistence\Pagination\Exception\InvalidPaginationQueryException;
use PDO;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Throwable;

/** Checks that every domain reports a rejection by the pagination library as its own execution exception. */
#[CoversNothing]
final class AdminQueryFailureTest extends TestCase
{
    /** The shipped configuration is valid, so the connection raises the exception in place of the library. */
    #[DataProvider('failures')]
    public function testARejectionByThePaginationLibraryIsTranslated(string $domain, Throwable $failure): void
    {
        $pdo = $this->createStub(PDO::class);
        $pdo->method('prepare')->willThrowException($failure);
        $repository = self::create("$domain\\Repository\\Mysql\\{$domain}AdminQueryMysqlRepository", $pdo);
        $this->assertTrue(method_exists($repository, 'paginate'));

        try {
            $repository->paginate(self::create("$domain\\Criteria\\{$domain}AdminQueryRequestDTO"));
        } catch (Throwable $exception) {
            $this->assertSame("Maatify\\EventLogging\\$domain\\Exception\\{$domain}AdminQueryExecutionException", $exception::class);
            $this->assertSame($failure, $exception->getPrevious());

            return;
        }

        $this->fail('The rejection was swallowed.');
    }

    /** @return iterable<string, array{string, Throwable}> */
    public static function failures(): iterable
    {
        foreach (['AuthoritativeAudit', 'AuditTrail', 'SecuritySignals', 'BehaviorTrace', 'DiagnosticsTelemetry', 'DeliveryOperations'] as $domain) {
            yield "$domain configuration" => [$domain, new InvalidPaginationConfigurationException('rejected')];
            yield "$domain query" => [$domain, new InvalidPaginationQueryException('rejected')];
        }
    }

    private static function create(string $class, mixed ...$arguments): object
    {
        $class = "Maatify\\EventLogging\\$class";
        self::assertTrue(class_exists($class));

        return (new ReflectionClass($class))->newInstanceArgs($arguments);
    }
}
