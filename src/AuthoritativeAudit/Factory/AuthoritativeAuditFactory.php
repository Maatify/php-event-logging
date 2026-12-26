<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuthoritativeAudit\Factory;

use Maatify\EventLogging\AuthoritativeAudit\Repository\Mysql\AuthoritativeAuditAdminQueryMysqlRepository;
use Maatify\EventLogging\AuthoritativeAudit\Repository\Mysql\AuthoritativeAuditQueryMysqlRepository;
use Maatify\EventLogging\AuthoritativeAudit\Service\AuthoritativeAuditReader;
use Maatify\EventLogging\AuthoritativeAudit\Service\AuthoritativeAuditPolicyInterface;
use Maatify\EventLogging\AuthoritativeAudit\Repository\Mysql\AuthoritativeAuditOutboxWriterMysqlRepository;
use Maatify\EventLogging\AuthoritativeAudit\Service\AuthoritativeAuditRecorder;
use Maatify\SharedCommon\Contracts\ClockInterface;
use PDO;

/** Builds the authoritative audit recorder and reader with their MySQL storage. */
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
            new AuthoritativeAuditOutboxWriterMysqlRepository($pdo),
            $clock,
            $policy,
        );
    }

    /** @param PDO $pdo Connection to read from. It can differ from the one that records, such as a read replica. */
    public static function createReader(PDO $pdo): AuthoritativeAuditReader
    {
        return new AuthoritativeAuditReader(new AuthoritativeAuditAdminQueryMysqlRepository($pdo), new AuthoritativeAuditQueryMysqlRepository($pdo));
    }
}
