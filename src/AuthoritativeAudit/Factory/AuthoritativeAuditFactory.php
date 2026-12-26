<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuthoritativeAudit\Factory;

use Maatify\EventLogging\AuthoritativeAudit\Repository\Mysql\AuthoritativeAuditAdminQueryMysqlRepository;
use Maatify\EventLogging\AuthoritativeAudit\Repository\Mysql\AuthoritativeAuditQueryMysqlRepository;
use Maatify\EventLogging\AuthoritativeAudit\Repository\Mysql\AuthoritativeAuditReportMysqlRepository;
use Maatify\EventLogging\AuthoritativeAudit\Exception\AuthoritativeAuditInvalidArgumentException;
use Maatify\EventLogging\AuthoritativeAudit\Repository\Mysql\AuthoritativeAuditOutboxQueueMysqlRepository;
use Maatify\EventLogging\AuthoritativeAudit\Service\AuthoritativeAuditOutboxWorker;
use Maatify\EventLogging\AuthoritativeAudit\Service\AuthoritativeAuditReader;
use Maatify\EventLogging\AuthoritativeAudit\Service\AuthoritativeAuditPolicyInterface;
use Maatify\EventLogging\AuthoritativeAudit\Repository\Mysql\AuthoritativeAuditOutboxWriterMysqlRepository;
use Maatify\EventLogging\AuthoritativeAudit\Service\AuthoritativeAuditRecorder;
use Maatify\SharedCommon\Contracts\ClockInterface;
use PDO;

/** Builds the authoritative audit recorder, reader and outbox worker with their MySQL storage. */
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
        return new AuthoritativeAuditReader(
            new AuthoritativeAuditAdminQueryMysqlRepository($pdo),
            new AuthoritativeAuditQueryMysqlRepository($pdo),
            new AuthoritativeAuditReportMysqlRepository($pdo),
        );
    }

    /**
     * Builds the worker that copies events from the outbox to the log.
     *
     * @param PDO $pdo Connection to the outbox. The worker runs its own transactions on it.
     * @param PDO|null $logPdo Connection to the log, if the log is in another database. Null uses $pdo.
     * @param int $maxAttempts Failed attempts after which an event is set aside.
     *
     * @throws AuthoritativeAuditInvalidArgumentException When $maxAttempts is below 1.
     */
    public static function createOutboxWorker(
        PDO $pdo,
        ClockInterface $clock,
        ?PDO $logPdo = null,
        int $maxAttempts = 10,
    ): AuthoritativeAuditOutboxWorker {
        return new AuthoritativeAuditOutboxWorker(
            new AuthoritativeAuditOutboxQueueMysqlRepository($pdo, $logPdo ?? $pdo),
            $clock,
            $maxAttempts,
        );
    }
}
