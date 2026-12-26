<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuthoritativeAudit\DTO;

/** Outbox events that are not in the log yet. A host can raise an alert from these numbers. */
final readonly class AuthoritativeAuditOutboxStatusDTO implements \JsonSerializable
{
    /**
     * @param int $pending Events that wait for their first or next attempt.
     * @param int $setAside Events that the worker no longer tries, because every allowed attempt failed.
     * @param int|null $oldestPendingSeconds Age of the oldest event that waits. Null when none does.
     */
    public function __construct(
        public int $pending,
        public int $setAside,
        public ?int $oldestPendingSeconds,
    ) {}

    /** @return array<string, mixed> */
    public function jsonSerialize(): mixed
    {
        return [
            'pending' => $this->pending,
            'setAside' => $this->setAside,
            'oldestPendingSeconds' => $this->oldestPendingSeconds,
        ];
    }
}
