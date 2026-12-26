<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuditTrail\Factory;

use Maatify\EventLogging\AuditTrail\Repository\Mysql\AuditTrailAdminQueryMysqlRepository;
use Maatify\EventLogging\AuditTrail\Repository\Mysql\AuditTrailQueryMysqlRepository;
use Maatify\EventLogging\AuditTrail\Repository\Mysql\AuditTrailReportMysqlRepository;
use Maatify\EventLogging\AuditTrail\Service\AuditTrailReader;
use Maatify\EventLogging\AuditTrail\Service\AuditTrailPolicyInterface;
use Maatify\EventLogging\AuditTrail\Repository\Mysql\AuditTrailWriterMysqlRepository;
use Maatify\EventLogging\AuditTrail\Service\AuditTrailRecorder;
use Maatify\SharedCommon\Contracts\ClockInterface;
use PDO;
use Psr\Log\LoggerInterface;

/** Builds the audit trail recorder and reader with their MySQL storage. */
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

    /** @param PDO $pdo Connection to read from. It can differ from the one that records, such as a read replica. */
    public static function createReader(PDO $pdo): AuditTrailReader
    {
        return new AuditTrailReader(
            new AuditTrailAdminQueryMysqlRepository($pdo),
            new AuditTrailQueryMysqlRepository($pdo),
            new AuditTrailReportMysqlRepository($pdo),
        );
    }
}
