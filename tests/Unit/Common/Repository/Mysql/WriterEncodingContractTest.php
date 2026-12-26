<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\Common\Repository\Mysql;

use DateTimeImmutable;
use JsonException;
use JsonSerializable;
use Maatify\EventLogging\AuthoritativeAudit\DTO\AuthoritativeAuditOutboxWriteDTO;
use Maatify\EventLogging\AuthoritativeAudit\Exception\AuthoritativeAuditStorageException;
use Maatify\EventLogging\AuthoritativeAudit\Repository\Mysql\AuthoritativeAuditOutboxWriterMysqlRepository;
use Maatify\EventLogging\Tests\Support\CyclicArrays;
use Maatify\EventLogging\Tests\Support\FakePdo;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

/** Only the outbox writer encodes. The other writers receive JSON text from their recorder. */
#[CoversNothing]
final class WriterEncodingContractTest extends TestCase
{
    public function testAPayloadWithoutAJsonFormIsAStorageFailure(): void
    {
        foreach (['invalid UTF-8' => ['note' => "\xB1"], 'cycle' => CyclicArrays::tree()] as $name => $payload) {
            $this->assertInstanceOf(JsonException::class, $this->failure($payload)->getPrevious(), $name);
        }
    }

    public function testWhatAnObjectInThePayloadThrowsIsAStorageFailure(): void
    {
        $failure = new RuntimeException('Not serializable');
        $exception = $this->failure(['value' => self::throwing($failure)]);
        $this->assertStringContainsString('Not serializable', $exception->getMessage());
        $this->assertInstanceOf(JsonException::class, $exception->getPrevious());
        $this->assertSame($failure, $exception->getPrevious()->getPrevious());

        $failure = new JsonException('Not serializable');
        $this->assertSame($failure, $this->failure(['value' => self::throwing($failure)])->getPrevious());
    }

    /** @param array<string, mixed> $payload */
    private function failure(array $payload): AuthoritativeAuditStorageException
    {
        $pdo = new FakePdo();

        try {
            (new AuthoritativeAuditOutboxWriterMysqlRepository($pdo))
                ->write(new AuthoritativeAuditOutboxWriteDTO('id', 'ADMIN', '1', 'update', 'doc', '1', 'LOW', $payload, 'corr', new DateTimeImmutable('2024-01-01')));
        } catch (AuthoritativeAuditStorageException $exception) {
            $this->assertNull($pdo->lastStatement);

            return $exception;
        }
        $this->fail('Expected the storage exception of the domain.');
    }

    private static function throwing(Throwable $failure): JsonSerializable
    {
        return new class ($failure) implements JsonSerializable {
            public function __construct(private readonly Throwable $failure) {}

            public function jsonSerialize(): never
            {
                throw $this->failure;
            }
        };
    }
}
