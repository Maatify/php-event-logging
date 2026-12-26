<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\BehaviorTrace\DTO;

use Maatify\EventLogging\BehaviorTrace\DTO\BehaviorTraceSummaryDTO;
use Maatify\EventLogging\Common\DTO\ActorCountDTO;
use Maatify\EventLogging\Common\DTO\ValueCountDTO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(BehaviorTraceSummaryDTO::class)]
final class BehaviorTraceSummaryDTOTest extends TestCase
{
    public function testItIsSerializedUnderTheNamesOfItsProperties(): void
    {
        $summary = new BehaviorTraceSummaryDTO(5, 2, [new ValueCountDTO('update', 4)], [new ActorCountDTO('user', '7', 3)], [new ValueCountDTO('invoice', 1)]);

        $this->assertSame(
            '{"events":5,"actors":2,"topActions":[{"value":"update","events":4}],'
            . '"topActors":[{"actorType":"user","actorId":"7","events":3}],"topEntityTypes":[{"value":"invoice","events":1}]}',
            json_encode($summary, JSON_THROW_ON_ERROR),
        );
    }
}
