<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuthoritativeAudit\Criteria;

use DateTimeImmutable;
use Maatify\EventLogging\Common\DateTimeFormat;
use Maatify\EventLogging\AuthoritativeAudit\Exception\AuthoritativeAuditInvalidArgumentException;

/** Position of the last event that `read()` returned. The next read continues after it. */
final readonly class AuthoritativeAuditCursorDTO implements \JsonSerializable
{
    /** @throws AuthoritativeAuditInvalidArgumentException When the UTC year of the date is not from 0 to 9999. */
    public function __construct(
        public DateTimeImmutable $lastOccurredAt,
        public int $lastId,
    ) {
        if (!DateTimeFormat::fitsStorage($this->lastOccurredAt)) {
            throw AuthoritativeAuditInvalidArgumentException::dateOutOfRange('lastOccurredAt');
        }
    }

    /**
     * Dates use ISO 8601 with microseconds and offset.
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): mixed
    {
        return [
            'lastOccurredAt' => $this->lastOccurredAt->format(DateTimeFormat::SERIALIZED),
            'lastId' => $this->lastId,
        ];
    }

}
