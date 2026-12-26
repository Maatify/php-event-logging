<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\Recorder;

use DateTimeImmutable;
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

        // No event value, then one own value at a time, then only own values. An empty text is a value too.
        $cases = [[[], '']];
        foreach ([...array_map(static fn(string $field): array => [$field], $fields), $fields] as $own) {
            $cases[] = [$own, '/own'];
            $cases[] = [$own, ''];
        }
        foreach ($cases as [$own, $value]) {
            $arguments = array_diff_key($given, array_flip($fields));
            $expected = array_intersect_key($stored, array_flip($fields));
            foreach ($own as $field) {
                $arguments[$field] = $expected[$field] = $value === '' ? '' : "$value-$field";
            }
            foreach (['record', 'recordCommand'] as $method) {
                $records = [];
                $recorder = self::with($this->recorder($event, $records), $context);
                self::call($event, $recorder, $method, $arguments);

                $this->assertCount(1, $records);
                $actual = array_intersect_key($records[0], array_flip(self::FIELDS));
                ksort($expected);
                ksort($actual);
                $this->assertSame($expected, $actual, $method);
            }
        }
    }

    /** @param Event $event */
    #[DataProvider('domains')]
    public function testTheContextFillsNoOtherField(array $event): void
    {
        $variants = RecordedEvents::variants($event);
        $expected = [
            ...$variants['missing fields']['stored'],
            ...array_intersect_key($variants['every field']['stored'], array_flip(self::FIELDS)),
        ];
        ksort($expected);

        foreach (['record', 'recordCommand'] as $method) {
            $records = [];
            $recorder = self::with($this->recorder($event, $records), self::context($variants['every field']['given']));
            self::call($event, $recorder, $method, $variants['missing fields']['given']);

            $this->assertCount(1, $records);
            $actual = array_diff_key($records[0], ['eventId' => null, 'occurredAt' => null]);
            ksort($actual);
            $this->assertSame($expected, $actual, $method);
        }
    }

    public function testTheReferrerPathOfTheContextIsSanitized(): void
    {
        $event = [...RecordedEvents::failOpen()]['AuditTrail'];
        $context = new RequestContext(referrerPath: 'https://host.example/reset-token/abc?token=secret');

        foreach (['record', 'recordCommand'] as $method) {
            $records = [];
            $arguments = ['eventKey' => 'customer.view', 'actorType' => 'admin', 'actorId' => 1, 'entityType' => 'customer', 'entityId' => 2];
            self::call($event, self::with($this->recorder($event, $records), $context), $method, $arguments);

            $this->assertSame(['/reset-token/[redacted]'], array_column($records, 'referrerPath'), $method);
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
            'failing subclass' => $given,
        ];
        foreach ($cases as $case => $arguments) {
            $logger = new SpyLogger();
            $recorder = new $event['recorder']($writer, new FixedClock(), $logger);
            if ($case === 'failing subclass') {
                $recorder = $this->getMockBuilder($event['recorder'])
                    ->setConstructorArgs([$writer, new FixedClock(), $logger])
                    ->onlyMethods(['recordCommand'])
                    ->getMock();
                $recorder->method('recordCommand')->willThrowException(new RuntimeException('Lost'));
            }
            $recorder = self::with($recorder, $context);
            $method = $case === 'recordCommand' ? 'recordCommand' : 'record';

            self::call($event, $recorder, $method, $arguments);
            self::call($event, $recorder, $method, [...$arguments, 'requestId' => 'own request']);
            self::call($event, $recorder, $method, [...$arguments, 'correlationId' => 'own correlation']);
            // A new context replaces the earlier one as a whole, in reports too.
            self::call($event, self::with($recorder, new RequestContext(correlationId: 'new correlation')), $method, $arguments);
            self::call($event, self::with($recorder, new RequestContext(requestId: 'new request')), $method, $arguments);

            $reported = array_map(
                static fn(array $log): array => [$log['context']['request_id'] ?? null, $log['context']['correlation_id'] ?? null],
                $logger->logs,
            );
            $this->assertSame([
                ['shared request', 'shared correlation'],
                ['own request', 'shared correlation'],
                ['shared request', 'own correlation'],
                [null, 'new correlation'],
                ['new request', null],
            ], $reported, $case);
            $reasons = array_column(array_column($logger->logs, 'context'), 'reason');
            $this->assertCount($case === 'rejected event' ? 5 : 0, $reasons, $case);
        }
    }

    /** @param Event $event */
    #[DataProvider('domains')]
    public function testACopyKeepsTheClassAndTheDependenciesOfTheRecorder(array $event): void
    {
        $policy = str_replace('Recorder', 'PolicyInterface', $event['recorder']);
        $this->assertTrue(interface_exists($policy));
        $records = [];
        $writer = $this->createStub($event['writer']);
        $writer->method('write')->willReturnCallback(static function (object $record) use (&$records): void {
            $records[] = get_object_vars($record);
        });
        $clock = new FixedClock(new DateTimeImmutable('2030-05-06T07:08:09.000010+00:00'));
        $logger = new SpyLogger();
        // A subclass that changes nothing. The policy stub accepts no metadata, which the logger must hear about.
        $recorder = $this->getMockBuilder($event['recorder'])
            ->setConstructorArgs([$writer, $clock, $logger, $this->createStub($policy)])
            ->onlyMethods([])
            ->getMock();
        $given = array_diff_key(RecordedEvents::variants($event)['every field']['given'], array_flip(self::FIELDS));

        $copy = self::with($recorder, new RequestContext(requestId: 'shared'));
        self::call($event, $copy, 'recordCommand', $given);

        $this->assertNotSame($event['recorder'], $recorder::class);
        $this->assertSame($recorder::class, $copy::class);
        $this->assertCount(1, $records);
        $this->assertSame('shared', $records[0]['requestId']);
        $this->assertSame($clock->now(), $records[0]['occurredAt']);
        $this->assertIsString($records[0]['metadata']);
        $this->assertStringStartsWith('{"error":', $records[0]['metadata']);
        $this->assertContains('warning', array_column($logger->logs, 'level'));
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
