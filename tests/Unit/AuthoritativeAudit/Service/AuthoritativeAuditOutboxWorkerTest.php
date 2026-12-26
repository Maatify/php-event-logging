<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\AuthoritativeAudit\Service;

use DateTimeImmutable;
use Maatify\EventLogging\AuthoritativeAudit\DTO\AuthoritativeAuditOutboxRunResultDTO;
use Maatify\EventLogging\AuthoritativeAudit\DTO\AuthoritativeAuditOutboxStatusDTO;
use Maatify\EventLogging\AuthoritativeAudit\Exception\AuthoritativeAuditInvalidArgumentException;
use Maatify\EventLogging\AuthoritativeAudit\Exception\AuthoritativeAuditStorageException;
use Maatify\EventLogging\AuthoritativeAudit\Repository\AuthoritativeAuditOutboxQueueInterface;
use Maatify\EventLogging\AuthoritativeAudit\Service\AuthoritativeAuditOutboxWorker;
use Maatify\EventLogging\Tests\Support\FixedClock;
use PDOException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AuthoritativeAuditOutboxWorker::class)]
#[CoversClass(AuthoritativeAuditOutboxRunResultDTO::class)]
#[CoversClass(AuthoritativeAuditOutboxStatusDTO::class)]
final class AuthoritativeAuditOutboxWorkerTest extends TestCase
{
    public function testARunReportsWhatItCopiedAndWhatIsLeft(): void
    {
        $now = new DateTimeImmutable('2030-01-01T10:00:00Z');
        $status = new AuthoritativeAuditOutboxStatusDTO(pending: 4, setAside: 2, oldestPendingSeconds: 90);
        $queue = $this->createMock(AuthoritativeAuditOutboxQueueInterface::class);
        $queue->expects($this->once())->method('due')->with($now, 7)->willReturn([11 => 0, 12 => 3, 13 => 0]);
        $copied = [];
        $queue->method('copy')->willReturnCallback(function (int $id, DateTimeImmutable $at) use (&$copied, $now): bool {
            $this->assertSame($now, $at);
            $copied[] = $id;

            return $id !== 12;
        });
        $queue->expects($this->never())->method('fail');
        $queue->method('status')->with($now)->willReturn($status);

        $result = (new AuthoritativeAuditOutboxWorker($queue, new FixedClock($now)))->run(7);

        $this->assertSame([11, 12, 13], $copied);
        $this->assertSame($status, $result->status);
        $this->assertSame(
            '{"copied":2,"failed":0,"status":{"pending":4,"setAside":2,"oldestPendingSeconds":90}}',
            json_encode($result, JSON_THROW_ON_ERROR),
        );
    }

    public function testTheWaitGrowsAndTheLastAttemptSetsTheEventAside(): void
    {
        $now = new DateTimeImmutable('2030-01-01T10:00:00Z');
        $due = array_combine(range(100, 110), range(0, 10));
        $queue = $this->createMock(AuthoritativeAuditOutboxQueueInterface::class);
        $queue->expects($this->once())->method('due')->with($now, 500)->willReturn($due);
        $queue->method('copy')->willThrowException(new AuthoritativeAuditStorageException('The outbox has no row for the event.'));
        $calls = [];
        $queue->method('fail')->willReturnCallback(
            static function (int $id, int $attempts, string $error, DateTimeImmutable $at, ?DateTimeImmutable $next) use (&$calls, $now): void {
                $calls[$id] = [$attempts, $error, $at === $now, $next === null ? null : $next->getTimestamp() - $now->getTimestamp()];
            },
        );
        $queue->method('status')->willReturn(new AuthoritativeAuditOutboxStatusDTO(0, 0, null));

        $result = (new AuthoritativeAuditOutboxWorker($queue, new FixedClock($now)))->run();

        $this->assertSame([0, 11], [$result->copied, $result->failed]);
        $expected = [];
        foreach ([60, 120, 240, 480, 960, 1920, 3600, 3600, 3600, null, null] as $failures => $wait) {
            $expected[100 + $failures] = [$failures + 1, 'The outbox has no row for the event.', true, $wait];
        }
        $this->assertSame($expected, $calls);
    }

    public function testOnlyTheClassAndCodesOfAFailureAreKept(): void
    {
        $cause = new PDOException('Data too long for a secret value');
        $cause->errorInfo = ['22001', 1406, 'Data too long for a secret value'];
        $queue = $this->createMock(AuthoritativeAuditOutboxQueueInterface::class);
        $queue->method('due')->willReturn([1 => 0]);
        $queue->method('copy')->willThrowException(new AuthoritativeAuditStorageException('A secret value', 0, $cause));
        $queue->expects($this->once())->method('fail')->with(1, 1, 'PDOException 0 22001 1406', $this->anything(), null);
        $queue->method('status')->willReturn(new AuthoritativeAuditOutboxStatusDTO(0, 1, null));

        $result = (new AuthoritativeAuditOutboxWorker($queue, new FixedClock(), 1))->run();

        $this->assertSame([0, 1], [$result->copied, $result->failed]);
    }

    public function testALongFailureIsCutToTheSizeOfItsColumn(): void
    {
        $queue = $this->createMock(AuthoritativeAuditOutboxQueueInterface::class);
        $queue->method('due')->willReturn([1 => 0]);
        $queue->method('copy')->willThrowException(new AuthoritativeAuditStorageException(str_repeat('é', 300)));
        $queue->expects($this->once())->method('fail')->with(1, 1, str_repeat('é', 255));
        $queue->method('status')->willReturn(new AuthoritativeAuditOutboxStatusDTO(1, 0, 0));

        (new AuthoritativeAuditOutboxWorker($queue, new FixedClock()))->run();
    }

    public function testAFailureThatCannotBeRecordedStopsTheRun(): void
    {
        $lost = new AuthoritativeAuditStorageException('Connection lost');
        $queue = $this->createMock(AuthoritativeAuditOutboxQueueInterface::class);
        $queue->method('due')->willReturn([1 => 0, 2 => 0]);
        $queue->expects($this->once())->method('copy')->willThrowException(new AuthoritativeAuditStorageException('Copy failed'));
        $queue->method('fail')->willThrowException($lost);

        try {
            (new AuthoritativeAuditOutboxWorker($queue, new FixedClock()))->run();
            $this->fail('The run reported success.');
        } catch (AuthoritativeAuditStorageException $caught) {
            $this->assertSame($lost, $caught);
        }
    }

    public function testStatusAndRetryAskTheQueue(): void
    {
        $now = new DateTimeImmutable('2030-01-01T10:00:00Z');
        $status = new AuthoritativeAuditOutboxStatusDTO(1, 5, 10);
        $queue = $this->createMock(AuthoritativeAuditOutboxQueueInterface::class);
        $queue->expects($this->once())->method('status')->with($now)->willReturn($status);
        $queue->expects($this->once())->method('retrySetAside')->willReturn(5);
        $worker = new AuthoritativeAuditOutboxWorker($queue, new FixedClock($now));

        $this->assertSame($status, $worker->status());
        $this->assertSame(5, $worker->retrySetAside());
    }

    public function testAWorkerNeedsAtLeastOneAttempt(): void
    {
        $this->expectException(AuthoritativeAuditInvalidArgumentException::class);

        new AuthoritativeAuditOutboxWorker($this->createStub(AuthoritativeAuditOutboxQueueInterface::class), new FixedClock(), 0);
    }
}
