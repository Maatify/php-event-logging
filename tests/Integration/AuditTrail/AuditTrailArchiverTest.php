<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Integration\AuditTrail;

use LogicException;
use Maatify\EventLogging\AuditTrail\Exception\AuditTrailStorageException;
use Maatify\EventLogging\AuditTrail\Factory\AuditTrailFactory;
use Maatify\EventLogging\AuditTrail\Repository\Mysql\AuditTrailArchiveMysqlRepository;
use Maatify\EventLogging\AuditTrail\Service\AuditTrailArchiver;
use Maatify\EventLogging\Common\DTO\RetentionRunResultDTO;
use Maatify\EventLogging\Common\Repository\Mysql\EventArchive;
use Maatify\EventLogging\Common\Repository\Mysql\OwnTransaction;
use Maatify\EventLogging\Tests\Integration\Support\ArchiverTestCase;
use Maatify\EventLogging\Tests\Support\FixedClock;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;

/** Moves and deletes old audit trail events on a real server. */
#[CoversClass(AuditTrailArchiver::class)]
#[CoversClass(AuditTrailArchiveMysqlRepository::class)]
#[CoversClass(EventArchive::class)]
#[CoversClass(OwnTransaction::class)]
final class AuditTrailArchiverTest extends ArchiverTestCase
{
    protected static function table(): string
    {
        return 'maa_event_logging_audit_trail';
    }

    protected static function requiredValues(): array
    {
        return [
            'actor_type' => "'user'",
            'event_key' => "'view'",
            'entity_type' => "'doc'",
            'metadata' => "'{}'",
        ];
    }

    protected static function nameColumn(): string
    {
        return 'event_key';
    }

    protected static function completeEvent(): string
    {
        return <<<'SQL'
            (id, event_id, actor_type, actor_id, event_key, entity_type, entity_id, subject_type, subject_id,
             referrer_route_name, referrer_path, referrer_host, correlation_id, request_id, route_name, ip_address, user_agent, metadata, occurred_at)
            VALUES (41, 'e41', 'user', 'Ab', 'عرض 🙂', 'doc', '7', 'customer', '9', 'from', '/path', 'host', 'corr', 'req', 'here', '::1', 'agent',
             '{"a": [1, 2.50, null], "ب": {}}', '2025-01-08 09:59:59.999999')
            SQL;
    }

    protected static function storageException(): string
    {
        return AuditTrailStorageException::class;
    }

    protected static function failureMessage(): string
    {
        return 'Failed to move or delete old audit trail events: ';
    }

    protected function callArchiver(PDO $pdo, FixedClock $clock, string $method, int $olderThanDays, ?int $limit): RetentionRunResultDTO
    {
        $archiver = AuditTrailFactory::createArchiver($pdo, $clock);
        $arguments = $limit === null ? [$olderThanDays] : [$olderThanDays, $limit];

        return match ($method) {
            'archive' => $archiver->archive(...$arguments),
            'deleteArchived' => $archiver->deleteArchived(...$arguments),
            'deleteWithoutArchiving' => $archiver->deleteWithoutArchiving(...$arguments),
            default => throw new LogicException("Unknown method: $method"),
        };
    }
}
