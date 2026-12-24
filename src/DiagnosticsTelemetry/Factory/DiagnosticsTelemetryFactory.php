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

final class DiagnosticsTelemetryFactory
{
    public static function create(
        PDO $pdo,
        ClockInterface $clock,
        ?LoggerInterface $psrLogger = null,
        ?DiagnosticsTelemetryPolicyInterface $policy = null,
    ): DiagnosticsTelemetryRecorder {
        return new DiagnosticsTelemetryRecorder(self::createLogger($pdo), $clock, $psrLogger, $policy);
    }

    public static function createLogger(PDO $pdo): DiagnosticsTelemetryLoggerInterface
    {
        return new DiagnosticsTelemetryLoggerMysqlRepository($pdo);
    }
}
