<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\BehaviorTrace\Criteria;

use DateTimeImmutable;
use Maatify\EventLogging\BehaviorTrace\Criteria\BehaviorTraceCursorDTO;
use PHPUnit\Framework\TestCase;

class BehaviorTraceCursorDTOTest extends TestCase
{
    public function testSerialization(): void
    {
        $date = new DateTimeImmutable('2023-01-01T12:00:00+00:00');
        $dto = new BehaviorTraceCursorDTO($date, 42);

        $expected = [
            'lastOccurredAt' => $date->format("Y-m-d\\TH:i:s.uP"),
            'lastId' => 42,
        ];

        $this->assertSame($expected, $dto->jsonSerialize());
    }
}
