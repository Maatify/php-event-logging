<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuditTrail\Factory;

use Maatify\EventLogging\AuditTrail\Repository\AuditTrailLoggerInterface;
use Maatify\EventLogging\AuditTrail\Service\AuditTrailPolicyInterface;
use Maatify\EventLogging\AuditTrail\Repository\Mysql\AuditTrailLoggerMysqlRepository;
use Maatify\EventLogging\AuditTrail\Service\AuditTrailRecorder;
use Maatify\SharedCommon\Contracts\ClockInterface;
use PDO;
use Psr\Log\LoggerInterface;

final class AuditTrailFactory
{
    public static function create(
        PDO $pdo,
        ClockInterface $clock,
        ?LoggerInterface $psrLogger = null,
        ?AuditTrailPolicyInterface $policy = null,
    ): AuditTrailRecorder {
        return new AuditTrailRecorder(self::createLogger($pdo), $clock, $psrLogger, $policy);
    }

    public static function createLogger(PDO $pdo): AuditTrailLoggerInterface
    {
        return new AuditTrailLoggerMysqlRepository($pdo);
    }
}
