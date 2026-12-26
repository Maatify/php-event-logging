<?php

declare(strict_types=1);

namespace Maatify\EventLogging\BehaviorTrace\Factory;

use Maatify\EventLogging\BehaviorTrace\Repository\Mysql\BehaviorTraceAdminQueryMysqlRepository;
use Maatify\EventLogging\BehaviorTrace\Repository\Mysql\BehaviorTraceArchiveMysqlRepository;
use Maatify\EventLogging\BehaviorTrace\Repository\Mysql\BehaviorTraceQueryMysqlRepository;
use Maatify\EventLogging\BehaviorTrace\Repository\Mysql\BehaviorTraceReportMysqlRepository;
use Maatify\EventLogging\BehaviorTrace\Service\BehaviorTraceArchiver;
use Maatify\EventLogging\BehaviorTrace\Service\BehaviorTraceReader;
use Maatify\EventLogging\BehaviorTrace\Service\BehaviorTracePolicyInterface;
use Maatify\EventLogging\BehaviorTrace\Repository\Mysql\BehaviorTraceWriterMysqlRepository;
use Maatify\EventLogging\BehaviorTrace\Service\BehaviorTraceRecorder;
use Maatify\SharedCommon\Contracts\ClockInterface;
use PDO;
use Psr\Log\LoggerInterface;

/** Builds the behavior trace recorder, reader and archiver with their MySQL storage. */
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

    /**
     * @param PDO $pdo Connection to read from. It can differ from the one that records, such as a read replica.
     * @param bool $includeArchive Whether to read the archive table as well, which must then exist. Every method then
     *     returns and counts the events of both tables as if they were in one.
     */
    public static function createReader(PDO $pdo, bool $includeArchive = false): BehaviorTraceReader
    {
        return new BehaviorTraceReader(
            new BehaviorTraceAdminQueryMysqlRepository($pdo, $includeArchive),
            new BehaviorTraceQueryMysqlRepository($pdo, $includeArchive),
            new BehaviorTraceReportMysqlRepository($pdo, $includeArchive),
        );
    }

    /** @param PDO $pdo Connection in autocommit mode to the database that records the events. */
    public static function createArchiver(PDO $pdo, ClockInterface $clock): BehaviorTraceArchiver
    {
        return new BehaviorTraceArchiver(new BehaviorTraceArchiveMysqlRepository($pdo), $clock);
    }
}
