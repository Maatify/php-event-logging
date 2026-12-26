<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuthoritativeAudit\DTO;

/** Result of one run of the outbox worker. */
final readonly class AuthoritativeAuditOutboxRunResultDTO implements \JsonSerializable
{
    /**
     * @param int $copied Events that this run copied to the log.
     * @param int $failed Events that this run could not copy. They wait for the next attempt or are set aside.
     * @param AuthoritativeAuditOutboxStatusDTO $status What is left after the run.
     */
    public function __construct(
        public int $copied,
        public int $failed,
        public AuthoritativeAuditOutboxStatusDTO $status,
    ) {}

    /** @return array<string, mixed> */
    public function jsonSerialize(): mixed
    {
        return [
            'copied' => $this->copied,
            'failed' => $this->failed,
            'status' => $this->status->jsonSerialize(),
        ];
    }
}
