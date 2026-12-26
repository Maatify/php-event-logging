<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\DeliveryOperations\DTO;

use Maatify\EventLogging\DeliveryOperations\DTO\DeliveryOperationsChannelStatusCountDTO;
use Maatify\EventLogging\DeliveryOperations\DTO\DeliveryOperationsProviderStatusCountDTO;
use Maatify\EventLogging\DeliveryOperations\DTO\DeliveryOperationsSummaryDTO;
use Maatify\EventLogging\Common\DTO\ValueCountDTO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DeliveryOperationsSummaryDTO::class)]
#[CoversClass(DeliveryOperationsChannelStatusCountDTO::class)]
#[CoversClass(DeliveryOperationsProviderStatusCountDTO::class)]
final class DeliveryOperationsSummaryDTOTest extends TestCase
{
    public function testItIsSerializedUnderTheNamesOfItsProperties(): void
    {
        $summary = new DeliveryOperationsSummaryDTO(
            5,
            2,
            [new ValueCountDTO('SENT', 4)],
            [new DeliveryOperationsChannelStatusCountDTO('email', 'SENT', 3)],
            [new DeliveryOperationsProviderStatusCountDTO('mailer', 'SENT', 2), new DeliveryOperationsProviderStatusCountDTO(null, 'QUEUED', 1)],
            [new ValueCountDTO('timeout', 1)],
        );

        $this->assertSame(
            '{"events":5,"actors":2,"topStatuses":[{"value":"SENT","events":4}],"topChannelStatuses":[{"channel":"email","status":"SENT","events":3}],'
            . '"topProviderStatuses":[{"provider":"mailer","status":"SENT","events":2},{"provider":null,"status":"QUEUED","events":1}],'
            . '"topErrorCodes":[{"value":"timeout","events":1}]}',
            json_encode($summary, JSON_THROW_ON_ERROR),
        );
    }
}
