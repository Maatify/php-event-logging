<?php

declare(strict_types=1);

namespace Maatify\EventLogging\SecuritySignals\Command;

use Maatify\EventLogging\SecuritySignals\Enum\SecuritySignalActorTypeEnum;
use Maatify\EventLogging\SecuritySignals\Enum\SecuritySignalSeverityEnum;
use Maatify\EventLogging\SecuritySignals\Exception\SecuritySignalsInvalidArgumentException;

/**
 * One security signal to record, as the host supplies it.
 *
 * Security signals describe suspicious or denied activity, such as failed logins. The recorder shortens long text,
 * redacts metadata under sensitive array keys, and adds the event ID and time.
 */
final readonly class RecordSecuritySignalCommand
{
    /**
     * @param string $signalType What was noticed, such as `failed_login`.
     * @param array<string, mixed>|null $metadata Extra details. Must not contain secrets; redaction finds them only
     *     by array key, not in other values or objects.
     * @throws SecuritySignalsInvalidArgumentException When the signal type is blank, or the actor ID is below 1.
     */
    public function __construct(
        public string $signalType,
        public string|SecuritySignalSeverityEnum $severity,
        public string|SecuritySignalActorTypeEnum $actorType,
        public ?int $actorId,
        public ?array $metadata = null,
        public ?string $correlationId = null,
        public ?string $requestId = null,
        public ?string $routeName = null,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {
        if (trim($this->signalType) === '') {
            throw new SecuritySignalsInvalidArgumentException('Security signal type must not be empty.');
        }
        if ($this->actorId !== null && $this->actorId < 1) {
            throw new SecuritySignalsInvalidArgumentException('Security signal actor id must be a positive integer when provided.');
        }
    }
}
