<?php

declare(strict_types=1);

namespace Maatify\EventLogging\SecuritySignals\Factory;

use Maatify\SharedCommon\Contracts\ClockInterface;
use Maatify\EventLogging\SecuritySignals\Repository\SecuritySignalsLoggerInterface;
use Maatify\EventLogging\SecuritySignals\Service\SecuritySignalsPolicyInterface;
use Maatify\EventLogging\SecuritySignals\Repository\Mysql\SecuritySignalsLoggerMysqlRepository;
use Maatify\EventLogging\SecuritySignals\Service\SecuritySignalsRecorder;
use PDO;
use Psr\Log\LoggerInterface;

/** Builds the security signal recorder with its MySQL storage. */
final class SecuritySignalsFactory
{
    /**
     * @param LoggerInterface|null $psrLogger Receives the problems that the recorder does not throw. Without it they
     *     are not reported.
     * @param SecuritySignalsPolicyInterface|null $policy Null uses the default policy.
     */
    public static function create(
        PDO $pdo,
        ClockInterface $clock,
        ?LoggerInterface $psrLogger = null,
        ?SecuritySignalsPolicyInterface $policy = null,
    ): SecuritySignalsRecorder {
        return new SecuritySignalsRecorder(self::createLogger($pdo), $clock, $psrLogger, $policy);
    }

    /** Builds only the MySQL storage, for a host that creates the recorder itself. */
    public static function createLogger(PDO $pdo): SecuritySignalsLoggerInterface
    {
        return new SecuritySignalsLoggerMysqlRepository($pdo);
    }
}
