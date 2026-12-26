<?php

declare(strict_types=1);

namespace Maatify\EventLogging\BehaviorTrace\Factory;

use Maatify\EventLogging\BehaviorTrace\Repository\Mysql\BehaviorTraceAdminQueryMysqlRepository;
use Maatify\EventLogging\BehaviorTrace\Repository\Mysql\BehaviorTraceQueryMysqlRepository;
use Maatify\EventLogging\BehaviorTrace\Repository\Mysql\BehaviorTraceReportMysqlRepository;
use Maatify\EventLogging\BehaviorTrace\Service\BehaviorTraceReader;
use Maatify\EventLogging\BehaviorTrace\Service\BehaviorTracePolicyInterface;
use Maatify\EventLogging\BehaviorTrace\Repository\Mysql\BehaviorTraceWriterMysqlRepository;
use Maatify\EventLogging\BehaviorTrace\Service\BehaviorTraceRecorder;
use Maatify\SharedCommon\Contracts\ClockInterface;
use PDO;
use Psr\Log\LoggerInterface;

/** Builds the behavior trace recorder and reader with their MySQL storage. */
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
        return new BehaviorTraceRecorder(new BehaviorTraceWriterMysqlRepository($pdo), $clock, $psrLogger, $policy);
    }

    /** @param PDO $pdo Connection to read from. It can differ from the one that records, such as a read replica. */
    public static function createReader(PDO $pdo): BehaviorTraceReader
    {
        return new BehaviorTraceReader(
            new BehaviorTraceAdminQueryMysqlRepository($pdo),
            new BehaviorTraceQueryMysqlRepository($pdo),
            new BehaviorTraceReportMysqlRepository($pdo),
        );
    }
}
