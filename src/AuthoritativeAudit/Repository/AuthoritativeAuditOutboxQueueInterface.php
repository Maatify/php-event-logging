<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuthoritativeAudit\Repository;

use DateTimeImmutable;
use Maatify\EventLogging\AuthoritativeAudit\DTO\AuthoritativeAuditOutboxStatusDTO;
use Maatify\EventLogging\AuthoritativeAudit\Exception\AuthoritativeAuditStorageException;

/**
 * Outbox events that wait to be copied to the log.
 *
 * @internal
 */
interface AuthoritativeAuditOutboxQueueInterface
{
    /**
     * Returns the failed attempts of each event that is due, by pending ID, up to the limit.
     *
     * @return array<int, int>
     * @throws AuthoritativeAuditStorageException When the database fails or a transaction is already open.
     */
    public function due(DateTimeImmutable $now, int $limit): array;

    /**
     * Copies one event to the log and removes it from the queue, or does neither.
     *
     * @return bool False when the event is no longer due, or another worker holds it.
     * @throws AuthoritativeAuditStorageException When the event cannot be copied.
     */
    public function copy(int $id, DateTimeImmutable $now): bool;

    /**
     * Records a failed attempt. It throws instead when a database cannot be reached, because that is no fault of the
     * event.
     *
     * @param int $attempts Number of failed attempts, including this one.
     * @param DateTimeImmutable|null $nextAttemptAt Null sets the event aside.
     * @throws AuthoritativeAuditStorageException When a database fails.
     */
    public function fail(int $id, int $attempts, string $error, DateTimeImmutable $now, ?DateTimeImmutable $nextAttemptAt): void;

    /** @throws AuthoritativeAuditStorageException When the database fails. */
    public function status(DateTimeImmutable $now): AuthoritativeAuditOutboxStatusDTO;

    /**
     * Returns every event that was set aside to the queue, with new attempts, and tells how many there were.
     *
     * @throws AuthoritativeAuditStorageException When the database fails or a transaction is already open.
     */
    public function retrySetAside(): int;
}
