<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\AuditTrail\DTO;

use Maatify\EventLogging\AuditTrail\DTO\AuditTrailSummaryDTO;
use Maatify\EventLogging\Common\DTO\ActorCountDTO;
use Maatify\EventLogging\Common\DTO\ValueCountDTO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AuditTrailSummaryDTO::class)]
final class AuditTrailSummaryDTOTest extends TestCase
{
    public function testItIsSerializedUnderTheNamesOfItsProperties(): void
    {
        $summary = new AuditTrailSummaryDTO(5, 2, [new ValueCountDTO('view', 4)], [new ActorCountDTO('user', '7', 3)], [new ValueCountDTO('invoice', 1)]);

        $this->assertSame(
            '{"events":5,"actors":2,"topEventKeys":[{"value":"view","events":4}],'
            . '"topActors":[{"actorType":"user","actorId":"7","events":3}],"topEntityTypes":[{"value":"invoice","events":1}]}',
            json_encode($summary, JSON_THROW_ON_ERROR),
        );
    }
}
