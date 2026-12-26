<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Common\DTO;

use DateTimeImmutable;
use JsonSerializable;
use Maatify\EventLogging\Common\DateTimeFormat;

/** How many events of a trend happened in one period. The period ends where the next one starts. */
final readonly class TrendPointDTO implements JsonSerializable
{
    /**
     * @param DateTimeImmutable $start First instant of the period, in the time zone of the trend. The first period of
     *     a trend can start before the requested range, but only events of the range are counted.
     */
    public function __construct(
        public DateTimeImmutable $start,
        public int $events,
    ) {}

    /**
     * The date uses ISO 8601 with microseconds and offset.
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'start' => $this->start->format(DateTimeFormat::SERIALIZED),
            'events' => $this->events,
        ];
    }
}
