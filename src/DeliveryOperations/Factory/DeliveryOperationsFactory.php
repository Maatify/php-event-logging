<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DeliveryOperations\Factory;

use Maatify\EventLogging\DeliveryOperations\Repository\Mysql\DeliveryOperationsAdminQueryMysqlRepository;
use Maatify\EventLogging\DeliveryOperations\Repository\Mysql\DeliveryOperationsQueryMysqlRepository;
use Maatify\EventLogging\DeliveryOperations\Repository\Mysql\DeliveryOperationsReportMysqlRepository;
use Maatify\EventLogging\DeliveryOperations\Service\DeliveryOperationsReader;
use Maatify\SharedCommon\Contracts\ClockInterface;
use Maatify\EventLogging\DeliveryOperations\Service\DeliveryOperationsPolicyInterface;
use Maatify\EventLogging\DeliveryOperations\Repository\Mysql\DeliveryOperationsWriterMysqlRepository;
use Maatify\EventLogging\DeliveryOperations\Service\DeliveryOperationsRecorder;
use PDO;
use Psr\Log\LoggerInterface;

/** Builds the delivery operation recorder and reader with their MySQL storage. */
final class DeliveryOperationsFactory
{
    /**
     * @param LoggerInterface|null $psrLogger Receives the problems that the recorder does not throw. Without it they
     *     are not reported.
     * @param DeliveryOperationsPolicyInterface|null $policy Null uses the default policy.
     */
    public static function create(
        PDO $pdo,
        ClockInterface $clock,
        ?LoggerInterface $psrLogger = null,
        ?DeliveryOperationsPolicyInterface $policy = null,
    ): DeliveryOperationsRecorder {
        return new DeliveryOperationsRecorder(new DeliveryOperationsWriterMysqlRepository($pdo), $clock, $psrLogger, $policy);
    }

    /** @param PDO $pdo Connection to read from. It can differ from the one that records, such as a read replica. */
    public static function createReader(PDO $pdo): DeliveryOperationsReader
    {
        return new DeliveryOperationsReader(
            new DeliveryOperationsAdminQueryMysqlRepository($pdo),
            new DeliveryOperationsQueryMysqlRepository($pdo),
            new DeliveryOperationsReportMysqlRepository($pdo),
        );
    }
}
