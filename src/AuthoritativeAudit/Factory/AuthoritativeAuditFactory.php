<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuthoritativeAudit\Factory;

use Maatify\EventLogging\AuthoritativeAudit\Repository\AuthoritativeAuditOutboxWriterInterface;
use Maatify\EventLogging\AuthoritativeAudit\Service\AuthoritativeAuditPolicyInterface;
use Maatify\EventLogging\AuthoritativeAudit\Repository\Mysql\AuthoritativeAuditOutboxWriterMysqlRepository;
use Maatify\EventLogging\AuthoritativeAudit\Service\AuthoritativeAuditRecorder;
use Maatify\SharedCommon\Contracts\ClockInterface;
use PDO;

final class AuthoritativeAuditFactory
{
    public static function create(
        PDO $pdo,
        ClockInterface $clock,
        ?AuthoritativeAuditPolicyInterface $policy = null,
    ): AuthoritativeAuditRecorder {
        return new AuthoritativeAuditRecorder(
            self::createWriter($pdo),
            $clock,
            $policy,
        );
    }

    public static function createWriter(PDO $pdo): AuthoritativeAuditOutboxWriterInterface
    {
        return new AuthoritativeAuditOutboxWriterMysqlRepository($pdo);
    }
}
