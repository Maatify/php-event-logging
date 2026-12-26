<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Integration\BehaviorTrace;

use LogicException;
use Maatify\EventLogging\BehaviorTrace\Exception\BehaviorTraceStorageException;
use Maatify\EventLogging\BehaviorTrace\Factory\BehaviorTraceFactory;
use Maatify\EventLogging\BehaviorTrace\Repository\Mysql\BehaviorTraceArchiveMysqlRepository;
use Maatify\EventLogging\BehaviorTrace\Service\BehaviorTraceArchiver;
use Maatify\EventLogging\Common\DTO\RetentionRunResultDTO;
use Maatify\EventLogging\Common\Repository\Mysql\EventArchive;
use Maatify\EventLogging\Common\Repository\Mysql\OwnTransaction;
use Maatify\EventLogging\Tests\Integration\Support\ArchiverTestCase;
use Maatify\EventLogging\Tests\Support\FixedClock;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;

/** Moves and deletes old behavior trace events on a real server. */
#[CoversClass(BehaviorTraceArchiver::class)]
#[CoversClass(BehaviorTraceArchiveMysqlRepository::class)]
#[CoversClass(EventArchive::class)]
#[CoversClass(OwnTransaction::class)]
final class BehaviorTraceArchiverTest extends ArchiverTestCase
{
    protected static function table(): string
    {
        return 'maa_event_logging_behavior_trace';
    }

    protected static function requiredValues(): array
    {
        return [
            'actor_type' => "'user'",
            'action' => "'update'",
            'metadata' => "'{}'",
        ];
    }

    protected static function nameColumn(): string
    {
        return 'action';
    }

    protected static function completeEvent(): string
    {
        return <<<'SQL'
            (id, event_id, actor_type, actor_id, action, entity_type, entity_id, metadata, correlation_id, request_id, route_name,
             ip_address, user_agent, occurred_at)
            VALUES (41, 'e41', 'user', 'Ab', 'تعديل 🙂', 'doc', '7', '{"a": [1, 2.50, null], "ب": {}}', 'corr', 'req', 'here',
             '::1', 'agent', '2025-01-08 09:59:59.999999')
            SQL;
    }

    protected static function storageException(): string
    {
        return BehaviorTraceStorageException::class;
    }

    protected static function failureMessage(): string
    {
        return 'Failed to move or delete old behavior trace events: ';
    }

    protected function callArchiver(PDO $pdo, FixedClock $clock, string $method, int $olderThanDays, ?int $limit): RetentionRunResultDTO
    {
        $archiver = BehaviorTraceFactory::createArchiver($pdo, $clock);
        $arguments = $limit === null ? [$olderThanDays] : [$olderThanDays, $limit];

        return match ($method) {
            'archive' => $archiver->archive(...$arguments),
            'deleteArchived' => $archiver->deleteArchived(...$arguments),
            'deleteWithoutArchiving' => $archiver->deleteWithoutArchiving(...$arguments),
            default => throw new LogicException("Unknown method: $method"),
        };
    }
}
