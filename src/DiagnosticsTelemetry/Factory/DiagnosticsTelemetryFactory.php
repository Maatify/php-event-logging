<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DiagnosticsTelemetry\Factory;

use Maatify\SharedCommon\Contracts\ClockInterface;
use Maatify\EventLogging\DiagnosticsTelemetry\Repository\DiagnosticsTelemetryLoggerInterface;
use Maatify\EventLogging\DiagnosticsTelemetry\Service\DiagnosticsTelemetryPolicyInterface;
use Maatify\EventLogging\DiagnosticsTelemetry\Repository\Mysql\DiagnosticsTelemetryLoggerMysqlRepository;
use Maatify\EventLogging\DiagnosticsTelemetry\Service\DiagnosticsTelemetryRecorder;
use PDO;
use Psr\Log\LoggerInterface;

/** Builds the diagnostics telemetry recorder with its MySQL storage. */
final class DiagnosticsTelemetryFactory
{
    /**
     * @param LoggerInterface|null $psrLogger Receives the problems that the recorder does not throw. Without it they
     *     are not reported.
     * @param DiagnosticsTelemetryPolicyInterface|null $policy Null uses the default policy.
     */
    public static function create(
        PDO $pdo,
        ClockInterface $clock,
        ?LoggerInterface $psrLogger = null,
        ?DiagnosticsTelemetryPolicyInterface $policy = null,
    ): DiagnosticsTelemetryRecorder {
        return new DiagnosticsTelemetryRecorder(self::createLogger($pdo), $clock, $psrLogger, $policy);
    }

    /** Builds only the MySQL storage, for a host that creates the recorder itself. */
    public static function createLogger(PDO $pdo): DiagnosticsTelemetryLoggerInterface
    {
        return new DiagnosticsTelemetryLoggerMysqlRepository($pdo);
    }
}
