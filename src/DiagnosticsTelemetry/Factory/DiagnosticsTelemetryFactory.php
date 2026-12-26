<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DiagnosticsTelemetry\Factory;

use Maatify\EventLogging\DiagnosticsTelemetry\Repository\Mysql\DiagnosticsTelemetryAdminQueryMysqlRepository;
use Maatify\EventLogging\DiagnosticsTelemetry\Repository\Mysql\DiagnosticsTelemetryQueryMysqlRepository;
use Maatify\EventLogging\DiagnosticsTelemetry\Repository\Mysql\DiagnosticsTelemetryReportMysqlRepository;
use Maatify\EventLogging\DiagnosticsTelemetry\Service\DiagnosticsTelemetryReader;
use Maatify\SharedCommon\Contracts\ClockInterface;
use Maatify\EventLogging\DiagnosticsTelemetry\Service\DiagnosticsTelemetryPolicyInterface;
use Maatify\EventLogging\DiagnosticsTelemetry\Repository\Mysql\DiagnosticsTelemetryWriterMysqlRepository;
use Maatify\EventLogging\DiagnosticsTelemetry\Service\DiagnosticsTelemetryRecorder;
use PDO;
use Psr\Log\LoggerInterface;

/** Builds the diagnostics telemetry recorder and reader with their MySQL storage. */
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
        return new DiagnosticsTelemetryRecorder(new DiagnosticsTelemetryWriterMysqlRepository($pdo), $clock, $psrLogger, $policy);
    }

    /** @param PDO $pdo Connection to read from. It can differ from the one that records, such as a read replica. */
    public static function createReader(PDO $pdo): DiagnosticsTelemetryReader
    {
        return new DiagnosticsTelemetryReader(
            new DiagnosticsTelemetryAdminQueryMysqlRepository($pdo),
            new DiagnosticsTelemetryQueryMysqlRepository($pdo),
            new DiagnosticsTelemetryReportMysqlRepository($pdo),
        );
    }
}
