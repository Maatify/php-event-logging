<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\Common;

use Maatify\EventLogging\Common\HostId;
use Maatify\EventLogging\Tests\Support\RecordedEvents;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Throwable;

/** @phpstan-import-type Event from RecordedEvents */
#[CoversClass(HostId::class)]
final class HostIdTest extends TestCase
{
    /** @param Event $event */
    #[DataProvider('ids')]
    public function testEveryIdOfACommandFollowsTheSameRule(string $domain, array $event, string $field): void
    {
        $given = RecordedEvents::variants($event)['every field']['given'];
        $create = static fn(mixed $id): object => new $event['command'](...[...$given, $field => $id]);

        foreach ([[1, '1'], [PHP_INT_MAX, '9223372036854775807'], ['0', '0'], ['!', '!'], [str_repeat('~', 64), str_repeat('~', 64)]] as [$id, $text]) {
            $this->assertSame($text, get_object_vars($create($id))[$field]);
        }

        foreach ([0, -1, '', ' ', 'a b', ' a', "a\n", "a\x7F", 'é', "\xB1", str_repeat('x', 65)] as $id) {
            $caught = null;
            try {
                $create($id);
            } catch (Throwable $caught) {
            }
            $this->assertNotNull($caught);
            $this->assertSame("Maatify\\EventLogging\\$domain\\Exception\\{$domain}InvalidArgumentException", $caught::class);
            $this->assertStringEndsWith(' ' . HostId::RULE, $caught->getMessage());
        }
    }

    /** @return iterable<string, array{string, Event, string}> */
    public static function ids(): iterable
    {
        foreach (RecordedEvents::all() as $domain => $event) {
            foreach ((new ReflectionMethod($event['command'], '__construct'))->getParameters() as $parameter) {
                if ((string) $parameter->getType() === 'string|int|null') {
                    yield "$domain {$parameter->getName()}" => [$domain, $event, $parameter->getName()];
                }
            }
        }
    }
}
