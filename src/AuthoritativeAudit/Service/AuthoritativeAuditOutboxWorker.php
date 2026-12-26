<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuthoritativeAudit\Service;

use DateTimeImmutable;
use Maatify\EventLogging\AuthoritativeAudit\DTO\AuthoritativeAuditOutboxRunResultDTO;
use Maatify\EventLogging\AuthoritativeAudit\DTO\AuthoritativeAuditOutboxStatusDTO;
use Maatify\EventLogging\AuthoritativeAudit\Exception\AuthoritativeAuditInvalidArgumentException;
use Maatify\EventLogging\AuthoritativeAudit\Exception\AuthoritativeAuditStorageException;
use Maatify\EventLogging\AuthoritativeAudit\Factory\AuthoritativeAuditFactory;
use Maatify\EventLogging\AuthoritativeAudit\Repository\AuthoritativeAuditOutboxQueueInterface;
use Maatify\EventLogging\Common\FailureDescription;
use Maatify\SharedCommon\Contracts\ClockInterface;

/**
 * Copies authoritative audit events from the outbox to the log, where they can be read.
 *
 * The host calls `run()` regularly, such as from cron. Copying an event twice leaves one row, and several workers can
 * run at the same time. The outbox itself never changes. Create a worker with
 * {@see AuthoritativeAuditFactory::createOutboxWorker()}.
 */
final readonly class AuthoritativeAuditOutboxWorker
{
    private const int FIRST_RETRY_SECONDS = 60;
    private const int LONGEST_RETRY_SECONDS = 3600;

    /**
     * @internal Use the factory, because the queue is not part of the public contract.
     *
     * @throws AuthoritativeAuditInvalidArgumentException When $maxAttempts is below 1.
     */
    public function __construct(
        private AuthoritativeAuditOutboxQueueInterface $queue,
        private ClockInterface $clock,
        private int $maxAttempts = 10,
    ) {
        if ($maxAttempts < 1) {
            throw new AuthoritativeAuditInvalidArgumentException('The outbox worker needs at least one attempt.');
        }
    }

    /**
     * Copies up to $limit events that are due. A limit below 1 is raised to 1.
     *
     * An event that cannot be copied does not stop the others. It is tried again after 1 minute, then after 2, 4 and
     * so on up to 60 minutes, and is set aside after the last allowed attempt.
     *
     * Call it outside a transaction, because each event gets its own.
     *
     * @throws AuthoritativeAuditStorageException When a database cannot be reached, the pending table cannot be used, or
     *     a transaction is open. Events that were already copied stay copied, and the others wait for the next run.
     */
    public function run(int $limit = 500): AuthoritativeAuditOutboxRunResultDTO
    {
        $copied = 0;
        $failed = 0;

        foreach ($this->queue->due($this->clock->now(), $limit) as $id => $attempts) {
            try {
                $copied += $this->queue->copy($id, $this->clock->now()) ? 1 : 0;
            } catch (AuthoritativeAuditStorageException $failure) {
                $this->fail($id, $attempts + 1, $failure);
                $failed++;
            }
        }

        return new AuthoritativeAuditOutboxRunResultDTO($copied, $failed, $this->status());
    }

    /**
     * Counts the events that are not in the log yet. It also works while no worker runs, so use it to monitor the worker.
     *
     * @throws AuthoritativeAuditStorageException When the database fails.
     */
    public function status(): AuthoritativeAuditOutboxStatusDTO
    {
        return $this->queue->status($this->clock->now());
    }

    /**
     * Lets the next run try every event again that was set aside. Call it when the cause is fixed, and
     * outside a transaction.
     *
     * @return int Number of these events.
     * @throws AuthoritativeAuditStorageException When the database fails or a transaction is open.
     */
    public function retrySetAside(): int
    {
        return $this->queue->retrySetAside();
    }

    /** @throws AuthoritativeAuditStorageException When a database cannot be reached. */
    private function fail(int $id, int $attempts, AuthoritativeAuditStorageException $failure): void
    {
        $now = $this->clock->now();
        // Without a cause, the message is the package's own and contains no value of the event.
        $error = $failure->getPrevious() === null
            ? $failure->getMessage()
            : implode(' ', FailureDescription::of($failure->getPrevious()));

        $this->queue->fail($id, $attempts, mb_substr($error, 0, 255), $now, $attempts >= $this->maxAttempts ? null : $this->nextAttempt($now, $attempts));
    }

    private function nextAttempt(DateTimeImmutable $now, int $attempts): DateTimeImmutable
    {
        $seconds = min(self::LONGEST_RETRY_SECONDS, self::FIRST_RETRY_SECONDS * 2 ** min(10, $attempts - 1));

        return $now->modify("+{$seconds} seconds");
    }
}
