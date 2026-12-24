<?php

declare(strict_types=1);

namespace Maatify\EventLogging\BehaviorTrace\Factory;

use Maatify\EventLogging\BehaviorTrace\Service\BehaviorTracePolicyInterface;
use Maatify\EventLogging\BehaviorTrace\Repository\BehaviorTraceWriterInterface;
use Maatify\EventLogging\BehaviorTrace\Repository\Mysql\BehaviorTraceWriterMysqlRepository;
use Maatify\EventLogging\BehaviorTrace\Service\BehaviorTraceRecorder;
use Maatify\SharedCommon\Contracts\ClockInterface;
use PDO;
use Psr\Log\LoggerInterface;

/** Builds the behavior trace recorder with its MySQL storage. */
final class BehaviorTraceFactory
{
    /**
     * @param LoggerInterface|null $psrLogger Receives the problems that the recorder does not throw. Without it they
     *     are not reported.
     * @param BehaviorTracePolicyInterface|null $policy Null uses the default policy.
     */
    public static function create(
        PDO $pdo,
        ClockInterface $clock,
        ?LoggerInterface $psrLogger = null,
        ?BehaviorTracePolicyInterface $policy = null,
    ): BehaviorTraceRecorder {
        return new BehaviorTraceRecorder(self::createWriter($pdo), $clock, $psrLogger, $policy);
    }

    /** Builds only the MySQL storage, for a host that creates the recorder itself. */
    public static function createWriter(PDO $pdo): BehaviorTraceWriterInterface
    {
        return new BehaviorTraceWriterMysqlRepository($pdo);
    }
}
