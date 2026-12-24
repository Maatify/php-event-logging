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

final class DeliveryOperationsFactory
{
    public static function create(
        PDO $pdo,
        ClockInterface $clock,
        ?LoggerInterface $psrLogger = null,
        ?DeliveryOperationsPolicyInterface $policy = null,
    ): DeliveryOperationsRecorder {
        return new DeliveryOperationsRecorder(self::createLogger($pdo), $clock, $psrLogger, $policy);
    }

    public static function createLogger(PDO $pdo): DeliveryOperationsLoggerInterface
    {
        return new DeliveryOperationsLoggerMysqlRepository($pdo);
    }
}
