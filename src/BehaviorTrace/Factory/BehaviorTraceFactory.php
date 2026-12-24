<?php

declare(strict_types=1);

namespace Maatify\EventLogging\BehaviorTrace\Factory;

use Maatify\EventLogging\BehaviorTrace\Service\BehaviorTracePolicyInterface;
use Maatify\EventLogging\BehaviorTrace\Repository\BehaviorTraceWriterInterface;
use Maatify\EventLogging\BehaviorTrace\Repository\Mysql\BehaviorTraceWriterMysqlRepository;
use Maatify\EventLogging\BehaviorTrace\Service\BehaviorTraceRecorder;
use Maatify\SharedCommon\Contracts\ClockInterface;
use PDO;
use Psr\Log\LoggerInterface;

final class BehaviorTraceFactory
{
    public static function create(
        PDO $pdo,
        ClockInterface $clock,
        ?LoggerInterface $psrLogger = null,
        ?BehaviorTracePolicyInterface $policy = null,
    ): BehaviorTraceRecorder {
        return new BehaviorTraceRecorder(self::createWriter($pdo), $clock, $psrLogger, $policy);
    }

    public static function createWriter(PDO $pdo): BehaviorTraceWriterInterface
    {
        return new BehaviorTraceWriterMysqlRepository($pdo);
    }
}
