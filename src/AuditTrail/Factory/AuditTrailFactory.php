<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuditTrail\Factory;

use Maatify\EventLogging\AuditTrail\Service\AuditTrailPolicyInterface;
use Maatify\EventLogging\AuditTrail\Repository\Mysql\AuditTrailLoggerMysqlRepository;
use Maatify\EventLogging\AuditTrail\Service\AuditTrailRecorder;
use Maatify\SharedCommon\Contracts\ClockInterface;
use PDO;
use Psr\Log\LoggerInterface;

/** Builds the audit trail recorder with its MySQL storage. */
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
        return new AuditTrailRecorder(new AuditTrailLoggerMysqlRepository($pdo), $clock, $psrLogger, $policy);
    }
}
