<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\BehaviorTrace\Service;

use DateTimeImmutable;
use Maatify\EventLogging\BehaviorTrace\Exception\BehaviorTraceInvalidArgumentException;
use Maatify\EventLogging\BehaviorTrace\Repository\BehaviorTraceArchiveInterface;
use Maatify\EventLogging\BehaviorTrace\Service\BehaviorTraceArchiver;
use Maatify\EventLogging\Common\DTO\RetentionRunResultDTO;
use Maatify\EventLogging\Tests\Support\FixedClock;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(BehaviorTraceArchiver::class)]
#[CoversClass(RetentionRunResultDTO::class)]
final class BehaviorTraceArchiverTest extends TestCase
{
    #[DataProvider('operations')]
    public function testADayHas24HoursInEveryTimeZone(string $method, string $operation): void
    {
        // The clock in Cairo moved forward on 25 April 2025, so its calendar would give another hour.
        $clock = new FixedClock(new DateTimeImmutable('2025-04-26T10:00:00.123456 Africa/Cairo'));
        $result = new RetentionRunResultDTO(3, true);
        $archive = $this->createMock(BehaviorTraceArchiveInterface::class);
        $archive->expects($this->exactly(3))->method($operation)->willReturnCallback(
            function (DateTimeImmutable $before, int $limit) use ($result): RetentionRunResultDTO {
                $this->assertSame([
                    10000 => '2025-04-24T07:00:00.123456+00:00',
                    7 => '2025-04-25T07:00:00.123456+00:00',
                    -1 => '1925-05-21T07:00:00.123456+00:00',
                ][$limit], $before->format('Y-m-d\TH:i:s.uP'));

                return $result;
            },
        );
        $archiver = new BehaviorTraceArchiver($archive, $clock);

        $this->assertSame($result, $archiver->{$method}(2));
        $this->assertSame($result, $archiver->{$method}(1, 7));
        $this->assertSame($result, $archiver->{$method}(36500, -1));
        $this->assertSame('{"events":3,"hasMore":true}', json_encode($result, JSON_THROW_ON_ERROR));
    }

    #[DataProvider('operations')]
    public function testAnAgeOutOfRangeIsRejectedBeforeAnythingChanges(string $method, string $operation): void
    {
        $archive = $this->createMock(BehaviorTraceArchiveInterface::class);
        $archive->expects($this->never())->method($operation);
        $archiver = new BehaviorTraceArchiver($archive, new FixedClock());

        foreach ([0, -1, 36501, PHP_INT_MAX, PHP_INT_MIN] as $days) {
            try {
                $archiver->{$method}($days);
                $this->fail("$days days were accepted.");
            } catch (BehaviorTraceInvalidArgumentException $rejected) {
                $this->assertSame('olderThanDays must be from 1 to 36500', $rejected->getMessage());
            }
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function operations(): iterable
    {
        yield 'archive' => ['archive', 'move'];
        yield 'deleteArchived' => ['deleteArchived', 'deleteArchived'];
        yield 'deleteWithoutArchiving' => ['deleteWithoutArchiving', 'delete'];
    }
}
