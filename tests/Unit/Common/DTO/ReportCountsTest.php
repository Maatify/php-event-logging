<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\Common\DTO;

use DateTimeImmutable;
use Maatify\EventLogging\Common\DTO\ActorCountDTO;
use Maatify\EventLogging\Common\DTO\TrendPointDTO;
use Maatify\EventLogging\Common\DTO\ValueCountDTO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ActorCountDTO::class)]
#[CoversClass(TrendPointDTO::class)]
#[CoversClass(ValueCountDTO::class)]
final class ReportCountsTest extends TestCase
{
    public function testEveryCountIsSerializedUnderTheNamesOfItsProperties(): void
    {
        $this->assertSame(['value' => 'view', 'events' => 3], (new ValueCountDTO('view', 3))->jsonSerialize());
        $this->assertSame(['value' => null, 'events' => 3], (new ValueCountDTO(null, 3))->jsonSerialize());
        $this->assertSame(['actorType' => 'user', 'actorId' => '7', 'events' => 3], (new ActorCountDTO('user', '7', 3))->jsonSerialize());
        $this->assertSame(['actorType' => 'user', 'actorId' => null, 'events' => 3], (new ActorCountDTO('user', null, 3))->jsonSerialize());
        $this->assertSame(
            ['start' => '2025-04-25T01:00:00.000000+03:00', 'events' => 3],
            (new TrendPointDTO(new DateTimeImmutable('2025-04-25T01:00:00+03:00'), 3))->jsonSerialize(),
        );
    }
}
