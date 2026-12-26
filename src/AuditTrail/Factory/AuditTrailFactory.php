<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuditTrail\Factory;

use Maatify\EventLogging\AuditTrail\Repository\Mysql\AuditTrailAdminQueryMysqlRepository;
use Maatify\EventLogging\AuditTrail\Repository\Mysql\AuditTrailArchiveMysqlRepository;
use Maatify\EventLogging\AuditTrail\Repository\Mysql\AuditTrailQueryMysqlRepository;
use Maatify\EventLogging\AuditTrail\Repository\Mysql\AuditTrailReportMysqlRepository;
use Maatify\EventLogging\AuditTrail\Service\AuditTrailArchiver;
use Maatify\EventLogging\AuditTrail\Service\AuditTrailReader;
use Maatify\EventLogging\AuditTrail\Service\AuditTrailPolicyInterface;
use Maatify\EventLogging\AuditTrail\Repository\Mysql\AuditTrailWriterMysqlRepository;
use Maatify\EventLogging\AuditTrail\Service\AuditTrailRecorder;
use Maatify\SharedCommon\Contracts\ClockInterface;
use PDO;
use Psr\Log\LoggerInterface;

/** Builds the audit trail recorder, reader and archiver with their MySQL storage. */
final class AuditTrailFactory
{
    /**
     * @param LoggerInterface|null $psrLogger Receives the problems that the recorder does not throw. Without it they
     *     are not reported.
     * @param AuditTrailPolicyInterface|null $policy Null uses the default policy.
     */
    public static function create(
        PDO $pdo,
        ClockInterface $clock,
        ?LoggerInterface $psrLogger = null,
        ?AuditTrailPolicyInterface $policy = null,
    ): AuditTrailRecorder {
        return new AuditTrailRecorder(new AuditTrailWriterMysqlRepository($pdo), $clock, $psrLogger, $policy);
    }

    /**
     * @param PDO $pdo Connection to read from. It can differ from the one that records, such as a read replica.
     * @param bool $includeArchive Whether to read the archive table as well, which must then exist. Every method then
     *     returns and counts the events of both tables as if they were in one.
     */
    public static function createReader(PDO $pdo, bool $includeArchive = false): AuditTrailReader
    {
        return new AuditTrailReader(
            new AuditTrailAdminQueryMysqlRepository($pdo, $includeArchive),
            new AuditTrailQueryMysqlRepository($pdo, $includeArchive),
            new AuditTrailReportMysqlRepository($pdo, $includeArchive),
        );
    }

    /** @param PDO $pdo Connection in autocommit mode to the database that records the events. */
    public static function createArchiver(PDO $pdo, ClockInterface $clock): AuditTrailArchiver
    {
        return new AuditTrailArchiver(new AuditTrailArchiveMysqlRepository($pdo), $clock);
    }
}
