<?php

declare(strict_types=1);

namespace Maatify\EventLogging\SecuritySignals\Factory;

use Maatify\SharedCommon\Contracts\ClockInterface;
use Maatify\EventLogging\SecuritySignals\Service\SecuritySignalsPolicyInterface;
use Maatify\EventLogging\SecuritySignals\Repository\Mysql\SecuritySignalsWriterMysqlRepository;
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
        return new SecuritySignalsRecorder(new SecuritySignalsWriterMysqlRepository($pdo), $clock, $psrLogger, $policy);
    }
}
