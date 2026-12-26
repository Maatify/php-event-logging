<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Common;

use PDOException;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reports fail-open recorder problems without letting the fallback logger affect recording.
 *
 * A failure is described only by its class and codes. Its message, its trace and the object itself can contain values
 * of the event, so they never reach the logger. The one exception is a reason that a recorder passes itself, when the
 * package's own command rejected the event.
 *
 * @internal
 */
final readonly class FailOpenReporter
{
    public function __construct(
        private ?LoggerInterface $logger,
        private ?string $requestId = null,
        private ?string $correlationId = null,
    ) {}

    /** Returns a reporter that uses these identifiers for every event that does not have its own. */
    public function withIdentifiers(?string $requestId, ?string $correlationId): self
    {
        return new self($this->logger, $requestId, $correlationId);
    }

    /** Returns a reporter that adds the identifiers of one event to its reports. */
    public function forEvent(?string $requestId, ?string $correlationId): self
    {
        return new self($this->logger, $requestId ?? $this->requestId, $correlationId ?? $this->correlationId);
    }

    /**
     * Reports degraded data. The event is still recorded when the logger itself fails.
     *
     * @param array<string, int|string> $context Must not contain text of an exception. Pass the exception as $failure.
     */
    public function warning(string $message, array $context, ?Throwable $failure = null): void
    {
        try {
            $this->logger?->warning($message, [...$context, ...$this->identifiers(), ...($failure === null ? [] : self::describe($failure))]);
        } catch (Throwable) {
            // A failing fallback logger must not drop the event or reach the caller.
        }
    }

    /**
     * Reports an event that could not be recorded.
     *
     * @param array<string, int|string> $context Must not contain text of an exception, except the message of the
     *     package's own command.
     */
    public function error(string $message, Throwable $failure, array $context = []): void
    {
        try {
            $this->logger?->error($message, [...$context, ...$this->identifiers(), ...self::describe($failure)]);
        } catch (Throwable) {
            // A failing fallback logger must not reach the caller.
        }
    }

    /**
     * The identifiers as they are stored, without those that the event does not have.
     *
     * @return array<string, string>
     */
    private function identifiers(): array
    {
        return array_filter([
            'request_id' => TextLimiter::limitNullable($this->requestId, 64),
            'correlation_id' => TextLimiter::limitNullable($this->correlationId, 36),
        ], static fn(?string $identifier): bool => $identifier !== null);
    }

    /**
     * The database codes come from the first `PDOException` in the chain, because storage exceptions wrap it. A code
     * that does not have the expected form is left out, because an exception can hold any text there.
     *
     * @return array<string, int|string>
     */
    private static function describe(Throwable $failure): array
    {
        // The class name of an anonymous class continues with a null byte and the path of its file.
        $description = ['exception_class' => explode("\0", $failure::class, 2)[0]];
        if (is_int($failure->getCode())) {
            $description['exception_code'] = $failure->getCode();
        }

        $database = $failure;
        while ($database !== null && ! $database instanceof PDOException) {
            $database = $database->getPrevious();
        }
        if ($database === null) {
            return $description;
        }

        try {
            // A subclass can run its own code here, so the value is read only once.
            $errorInfo = $database->errorInfo;
        } catch (Throwable) {
            $errorInfo = null;
        }

        foreach ([$errorInfo[0] ?? null, $database->getCode()] as $state) {
            if (is_string($state) && preg_match('/^[0-9A-Z]{5}$/D', $state) === 1) {
                $description['sqlstate'] = $state;
                break;
            }
        }
        if (is_int($errorInfo[1] ?? null)) {
            $description['driver_code'] = $errorInfo[1];
        }

        return $description;
    }
}
