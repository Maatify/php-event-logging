<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\AuthoritativeAudit\Command;

use Maatify\EventLogging\AuthoritativeAudit\Exception\AuthoritativeAuditInvalidArgumentException;
use Maatify\EventLogging\AuthoritativeAudit\Command\RecordAuthoritativeAuditCommand;
use PHPUnit\Framework\TestCase;

class RecordAuthoritativeAuditCommandTest extends TestCase
{
    public function testValidConstructionWithScalarEnums(): void
    {
        $command = new RecordAuthoritativeAuditCommand(
            'CREATE',
            'HIGH',
            'ADMIN',
            456,
            'USER',
            123,
            ['foo' => 'bar'],
            'corr-123',
        );

        $this->assertSame('CREATE', $command->action);
        $this->assertSame('USER', $command->targetType);
        $this->assertSame('123', $command->targetId);
        $this->assertSame('HIGH', $command->riskLevel);
        $this->assertSame('ADMIN', $command->actorType);
        $this->assertSame('456', $command->actorId);
        $this->assertSame(['foo' => 'bar'], $command->payload);
        $this->assertSame('corr-123', $command->correlationId);
    }

    public function testValidConstructionWithNullOptionals(): void
    {
        $command = new RecordAuthoritativeAuditCommand(
            'LOGIN',
            'LOW',
            'ANONYMOUS',
            null,
            'SYSTEM',
            null,
            [],
            'corr-456',
        );

        $this->assertNull($command->targetId);
        $this->assertNull($command->actorId);
    }

    public function testThrowsOnEmptyAction(): void
    {
        $this->expectException(AuthoritativeAuditInvalidArgumentException::class);
        $this->expectExceptionMessage('Authoritative audit action must not be empty.');

        new RecordAuthoritativeAuditCommand(
            '   ',
            'LOW',
            'ADMIN',
            1,
            'USER',
            1,
            [],
            'corr-123',
        );
    }

    public function testThrowsOnEmptyTargetType(): void
    {
        $this->expectException(AuthoritativeAuditInvalidArgumentException::class);
        $this->expectExceptionMessage('Authoritative audit target type must not be empty.');

        new RecordAuthoritativeAuditCommand(
            'CREATE',
            'LOW',
            'ADMIN',
            1,
            '',
            1,
            [],
            'corr-123',
        );
    }

    public function testThrowsOnEmptyCorrelationId(): void
    {
        $this->expectException(AuthoritativeAuditInvalidArgumentException::class);
        $this->expectExceptionMessage('Authoritative audit correlation id must not be empty.');

        new RecordAuthoritativeAuditCommand(
            'CREATE',
            'LOW',
            'ADMIN',
            1,
            'USER',
            1,
            [],
            '  ',
        );
    }

    public function testThrowsOnInvalidTargetId(): void
    {
        $this->expectException(AuthoritativeAuditInvalidArgumentException::class);
        $this->expectExceptionMessage('Authoritative audit target id must be a positive integer or 1 to 64 visible ASCII characters when provided.');

        new RecordAuthoritativeAuditCommand(
            'CREATE',
            'LOW',
            'ADMIN',
            1,
            'USER',
            0,
            [],
            'corr',
        );
    }

    public function testThrowsOnInvalidActorId(): void
    {
        $this->expectException(AuthoritativeAuditInvalidArgumentException::class);
        $this->expectExceptionMessage('Authoritative audit actor id must be a positive integer or 1 to 64 visible ASCII characters when provided.');

        new RecordAuthoritativeAuditCommand(
            'CREATE',
            'LOW',
            'ADMIN',
            -1,
            'USER',
            1,
            [],
            'corr',
        );
    }
}
