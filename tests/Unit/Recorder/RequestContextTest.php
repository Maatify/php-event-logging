<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\Recorder;

use Maatify\EventLogging\AuditTrail\Repository\AuditTrailWriterInterface;
use Maatify\EventLogging\AuditTrail\Service\AuditTrailDefaultPolicy;
use Maatify\EventLogging\AuditTrail\Service\AuditTrailRecorder;
use Maatify\EventLogging\Common\RequestContext;
use Maatify\EventLogging\Factory\EventLoggingProviderFactory;
use Maatify\EventLogging\Tests\Support\FakePdo;
use Maatify\EventLogging\Tests\Support\FixedClock;
use Maatify\EventLogging\Tests\Support\RecordedEvents;
use Maatify\EventLogging\Tests\Support\SpyLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use RuntimeException;

/**
 * Request data that a recorder adds to its events.
 *
 * @phpstan-import-type Event from RecordedEvents
 */
#[CoversClass(RequestContext::class)]
final class RequestContextTest extends TestCase
{
    private const array FIELDS = [
        'correlationId', 'requestId', 'routeName', 'ipAddress', 'userAgent',
        'referrerRouteName', 'referrerPath', 'referrerHost',
    ];

    /** @param Event $event */
    #[DataProvider('domains')]
    public function testAnEventGetsOnlyTheValuesThatItLeavesOut(array $event): void
    {
        ['given' => $given, 'stored' => $stored] = RecordedEvents::variants($event)['every field'];
        $fields = array_values(array_intersect(self::FIELDS, array_keys($given)));
        $this->assertGreaterThanOrEqual(2, count($fields));
        $context = self::context($given);

        // No event value, then one own value at a time, then only own values.
        foreach ([[], ...array_map(static fn(string $field): array => [$field], $fields), $fields] as $own) {
            $arguments = array_diff_key($given, array_flip($fields));
            $expected = array_intersect_key($stored, array_flip($fields));
            foreach ($own as $field) {
                $arguments[$field] = $field === 'referrerPath' ? '/own' : "own $field";
                $expected[$field] = $arguments[$field];
            }
            foreach (['record', 'recordCommand'] as $method) {
                $records = [];
                $recorder = self::with($this->recorder($event, $records), $context);
                self::call($event, $recorder, $method, $arguments);

                $this->assertCount(1, $records);
                $this->assertEquals($expected, array_intersect_key($records[0], array_flip(self::FIELDS)), $method);
            }
        }
    }

    /** @param Event $event */
    #[DataProvider('domains')]
    public function testEveryCopyHasItsOwnContext(array $event): void
    {
        $records = [];
        $given = array_diff_key(RecordedEvents::variants($event)['every field']['given'], array_flip(self::FIELDS));
        $original = $this->recorder($event, $records);
        $first = self::with($original, new RequestContext(correlationId: 'first', requestId: 'first'));
        $second = self::with($first, new RequestContext(correlationId: 'second'));

        foreach ([$original, $first, $second, $first, $original] as $recorder) {
            self::call($event, $recorder, 'record', $given);
        }

        $this->assertSame([null, 'first', 'second', 'first', null], array_column($records, 'correlationId'));
        // The second context replaces the first one as a whole.
        $this->assertSame([null, 'first', null, 'first', null], array_column($records, 'requestId'));
    }

    /** @param Event $event */
    #[DataProvider('domains')]
    public function testReportsHaveTheIdentifiersOfTheContext(array $event): void
    {
        $given = array_diff_key(RecordedEvents::variants($event)['every field']['given'], array_flip(self::FIELDS));
        $writer = $this->createStub($event['writer']);
        $writer->method('write')->willThrowException(new RuntimeException('Lost'));
        $context = new RequestContext(correlationId: 'shared correlation', requestId: 'shared request');

        $cases = [
            'record' => $given,
            'recordCommand' => $given,
            'rejected event' => [...$given, 'actorId' => ''],
        ];
        foreach ($cases as $case => $arguments) {
            $logger = new SpyLogger();
            $recorder = self::with(new $event['recorder']($writer, new FixedClock(), $logger), $context);
            $method = $case === 'recordCommand' ? 'recordCommand' : 'record';

            self::call($event, $recorder, $method, $arguments);
            self::call($event, $recorder, $method, [...$arguments, 'requestId' => 'own request']);

            $contexts = array_column($logger->logs, 'context');
            $this->assertSame(['shared request', 'own request'], array_column($contexts, 'request_id'), $case);
            $this->assertSame(['shared correlation', 'shared correlation'], array_column($contexts, 'correlation_id'), $case);
            $this->assertSame($case === 'rejected event' ? 2 : 0, count(array_column($contexts, 'reason')), $case);
        }
    }

    public function testACopyKeepsTheClassAndPolicyOfTheRecorder(): void
    {
        $policy = new class extends AuditTrailDefaultPolicy {
            public function validateMetadataSize(string $json): bool
            {
                return false;
            }
        };
        $records = [];
        $writer = $this->createStub(AuditTrailWriterInterface::class);
        $writer->method('write')->willReturnCallback(static function (object $record) use (&$records): void {
            $records[] = get_object_vars($record);
        });
        $recorder = new class ($writer, new FixedClock(), null, $policy) extends AuditTrailRecorder {};

        $copy = $recorder->withRequestContext(new RequestContext(requestId: 'shared'));
        $copy->record('customer.view', 'admin', 1, 'customer', 2, metadata: ['n' => 1]);

        $this->assertSame($recorder::class, $copy::class);
        $this->assertSame('{"error":"Metadata dropped due to size limit"}', $records[0]['metadata'] ?? null);
        $this->assertSame('shared', $records[0]['requestId'] ?? null);
    }

    public function testTheProviderGivesTheContextToTheFiveFailOpenRecorders(): void
    {
        $pdo = new FakePdo();
        $provider = EventLoggingProviderFactory::createDefault($pdo, new FixedClock());
        $shared = $provider->withRequestContext(new RequestContext(correlationId: 'shared correlation', requestId: 'shared request'));

        $this->assertSame($provider->authoritativeAudit(), $shared->authoritativeAudit());

        foreach (RecordedEvents::failOpen() as $domain => $event) {
            $given = array_diff_key(RecordedEvents::variants($event)['every field']['given'], array_flip(self::FIELDS));
            foreach ([[$shared, true], [$provider, false]] as [$source, $isShared]) {
                $recorder = (new ReflectionMethod($source, lcfirst($domain)))->invoke($source);
                $this->assertInstanceOf($event['recorder'], $recorder);
                self::call($event, $recorder, 'record', $given);

                $this->assertNotNull($pdo->lastStatement);
                $this->assertStringContainsString($event['table'] . ' ', $pdo->lastStatement->queryString . ' ');
                $values = [...$pdo->lastStatement->executedParams, ...$pdo->lastStatement->boundValues];
                $this->assertSame($isShared, in_array('shared request', $values, true), $domain);
                $this->assertSame($isShared, in_array('shared correlation', $values, true), $domain);
            }
        }
    }

    /** @return iterable<string, array{Event}> */
    public static function domains(): iterable
    {
        foreach (RecordedEvents::failOpen() as $domain => $event) {
            yield $domain => [$event];
        }
    }

    /**
     * Fields that the domain does not store hold a value as well, which must not appear in the event.
     *
     * @param array<string, mixed> $given
     */
    private static function context(array $given): RequestContext
    {
        $values = [];
        foreach (self::FIELDS as $field) {
            $value = $given[$field] ?? "unused $field";
            self::assertIsString($value);
            $values[$field] = $value;
        }

        return new RequestContext(...$values);
    }

    /**
     * @param Event $event
     * @param list<array<string, mixed>> $records Receives what the recorder writes.
     */
    private function recorder(array $event, array &$records): object
    {
        $writer = $this->createStub($event['writer']);
        $writer->method('write')->willReturnCallback(static function (object $record) use (&$records): void {
            $records[] = get_object_vars($record);
        });

        return new $event['recorder']($writer, new FixedClock());
    }

    private static function with(object $recorder, RequestContext $context): object
    {
        $copy = (new ReflectionMethod($recorder, 'withRequestContext'))->invoke($recorder, $context);
        self::assertIsObject($copy);
        self::assertNotSame($recorder, $copy);

        return $copy;
    }

    /**
     * @param Event $event
     * @param array<string, mixed> $arguments
     */
    private static function call(array $event, object $recorder, string $method, array $arguments): void
    {
        $arguments = $method === 'recordCommand' ? [new $event['command'](...$arguments)] : $arguments;
        (new ReflectionMethod($recorder, $method))->invokeArgs($recorder, $arguments);
    }
}
