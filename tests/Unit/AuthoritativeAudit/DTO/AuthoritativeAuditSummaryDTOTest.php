<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\AuthoritativeAudit\DTO;

use Maatify\EventLogging\AuthoritativeAudit\DTO\AuthoritativeAuditSummaryDTO;
use Maatify\EventLogging\Common\DTO\ActorCountDTO;
use Maatify\EventLogging\Common\DTO\ValueCountDTO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AuthoritativeAuditSummaryDTO::class)]
final class AuthoritativeAuditSummaryDTOTest extends TestCase
{
    public function testItIsSerializedUnderTheNamesOfItsProperties(): void
    {
        $summary = new AuthoritativeAuditSummaryDTO(5, 2, [new ValueCountDTO('role.assign', 4)], [new ValueCountDTO('HIGH', 5)], [new ActorCountDTO('admin', '7', 3)], [new ValueCountDTO('user', 1)]);

        $this->assertSame(
            '{"events":5,"actors":2,"topActions":[{"value":"role.assign","events":4}],"topRiskLevels":[{"value":"HIGH","events":5}],'
            . '"topActors":[{"actorType":"admin","actorId":"7","events":3}],"topTargetTypes":[{"value":"user","events":1}]}',
            json_encode($summary, JSON_THROW_ON_ERROR),
        );
    }
}
