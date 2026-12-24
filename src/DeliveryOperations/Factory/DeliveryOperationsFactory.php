<?php

declare(strict_types=1);

namespace Maatify\EventLogging\DeliveryOperations\Factory;

use Maatify\SharedCommon\Contracts\ClockInterface;
use Maatify\EventLogging\DeliveryOperations\Repository\DeliveryOperationsLoggerInterface;
use Maatify\EventLogging\DeliveryOperations\Service\DeliveryOperationsPolicyInterface;
use Maatify\EventLogging\DeliveryOperations\Repository\Mysql\DeliveryOperationsLoggerMysqlRepository;
use Maatify\EventLogging\DeliveryOperations\Service\DeliveryOperationsRecorder;
use PDO;
use Psr\Log\LoggerInterface;

/** Builds the delivery operation recorder with its MySQL storage. */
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
        return new DeliveryOperationsRecorder(self::createLogger($pdo), $clock, $psrLogger, $policy);
    }

    /** Builds only the MySQL storage, for a host that creates the recorder itself. */
    public static function createLogger(PDO $pdo): DeliveryOperationsLoggerInterface
    {
        return new DeliveryOperationsLoggerMysqlRepository($pdo);
    }
}
