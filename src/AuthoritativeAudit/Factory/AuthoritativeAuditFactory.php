<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuthoritativeAudit\Factory;

use Maatify\EventLogging\AuthoritativeAudit\Repository\AuthoritativeAuditOutboxWriterInterface;
use Maatify\EventLogging\AuthoritativeAudit\Service\AuthoritativeAuditPolicyInterface;
use Maatify\EventLogging\AuthoritativeAudit\Repository\Mysql\AuthoritativeAuditOutboxWriterMysqlRepository;
use Maatify\EventLogging\AuthoritativeAudit\Service\AuthoritativeAuditRecorder;
use Maatify\SharedCommon\Contracts\ClockInterface;
use PDO;

/** Builds the authoritative audit recorder with its MySQL storage. */
final class AuthoritativeAuditFactory
{
    /**
     * @param PDO $pdo Connection to write on. Use the one that holds the transaction of the audited change.
     * @param AuthoritativeAuditPolicyInterface|null $policy Null uses the default policy.
     */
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

    /** Builds only the MySQL storage, for a host that creates the recorder itself. */
    public static function createWriter(PDO $pdo): AuthoritativeAuditOutboxWriterInterface
    {
        return new AuthoritativeAuditOutboxWriterMysqlRepository($pdo);
    }
}
