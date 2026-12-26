<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\BehaviorTrace\DTO;

use DateTimeImmutable;
use Maatify\EventLogging\BehaviorTrace\DTO\BehaviorTraceRecordDTO;
use PHPUnit\Framework\TestCase;

final class BehaviorTraceRecordDTOTest extends TestCase
{
    public function testItSerializesFlatWithIsoDates(): void
    {
        $dto = new BehaviorTraceRecordDTO(
            eventId: 'evt-1',
            action: 'CLICK',
            entityType: 'BUTTON',
            entityId: '456',
            actorType: 'partner',
            actorId: '123',
            correlationId: 'corr',
            requestId: 'req',
            routeName: 'route',
            ipAddress: '127.0.0.1',
            userAgent: 'Mozilla',
            metadata: '{"foo":"bar"}',
            occurredAt: new DateTimeImmutable('2023-01-01T12:00:00.123456+02:00'),
        );

        $this->assertSame([
            'eventId' => 'evt-1',
            'action' => 'CLICK',
            'entityType' => 'BUTTON',
            'entityId' => '456',
            'actorType' => 'partner',
            'actorId' => '123',
            'correlationId' => 'corr',
            'requestId' => 'req',
            'routeName' => 'route',
            'ipAddress' => '127.0.0.1',
            'userAgent' => 'Mozilla',
            'metadata' => '{"foo":"bar"}',
            'occurredAt' => '2023-01-01T12:00:00.123456+02:00',
        ], $dto->jsonSerialize());
    }

    public function testMissingOptionalValuesStayNullAndKeepTheirKeys(): void
    {
        $dto = new BehaviorTraceRecordDTO(
            eventId: 'evt-1',
            action: 'CLICK',
            entityType: null,
            entityId: null,
            actorType: 'partner',
            actorId: null,
            correlationId: null,
            requestId: null,
            routeName: null,
            ipAddress: null,
            userAgent: null,
            metadata: '{}',
            occurredAt: new DateTimeImmutable('2023-01-01T12:00:00.123456+02:00'),
        );

        $this->assertSame([
            'eventId' => 'evt-1',
            'action' => 'CLICK',
            'entityType' => null,
            'entityId' => null,
            'actorType' => 'partner',
            'actorId' => null,
            'correlationId' => null,
            'requestId' => null,
            'routeName' => null,
            'ipAddress' => null,
            'userAgent' => null,
            'metadata' => '{}',
            'occurredAt' => '2023-01-01T12:00:00.123456+02:00',
        ], $dto->jsonSerialize());
    }
}
