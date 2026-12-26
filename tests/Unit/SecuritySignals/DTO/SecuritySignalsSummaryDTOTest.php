<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\SecuritySignals\DTO;

use Maatify\EventLogging\SecuritySignals\DTO\SecuritySignalsSummaryDTO;
use Maatify\EventLogging\Common\DTO\ActorCountDTO;
use Maatify\EventLogging\Common\DTO\ValueCountDTO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SecuritySignalsSummaryDTO::class)]
final class SecuritySignalsSummaryDTOTest extends TestCase
{
    public function testItIsSerializedUnderTheNamesOfItsProperties(): void
    {
        $summary = new SecuritySignalsSummaryDTO(5, 2, [new ValueCountDTO('login_failed', 4)], [new ValueCountDTO('WARNING', 5)], [new ActorCountDTO('user', '7', 3)], [new ValueCountDTO('192.0.2.1', 1)]);

        $this->assertSame(
            '{"events":5,"actors":2,"topSignalTypes":[{"value":"login_failed","events":4}],"topSeverities":[{"value":"WARNING","events":5}],'
            . '"topActors":[{"actorType":"user","actorId":"7","events":3}],"topIpAddresses":[{"value":"192.0.2.1","events":1}]}',
            json_encode($summary, JSON_THROW_ON_ERROR),
        );
    }
}
