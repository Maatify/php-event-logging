<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Support;

use DateTimeImmutable;
use Maatify\EventLogging\AuditTrail\Command\RecordAuditTrailCommand;
use Maatify\EventLogging\AuditTrail\Repository\AuditTrailWriterInterface;
use Maatify\EventLogging\AuditTrail\Service\AuditTrailRecorder;
use Maatify\EventLogging\AuthoritativeAudit\Command\RecordAuthoritativeAuditCommand;
use Maatify\EventLogging\AuthoritativeAudit\Repository\AuthoritativeAuditOutboxWriterInterface;
use Maatify\EventLogging\AuthoritativeAudit\Service\AuthoritativeAuditRecorder;
use Maatify\EventLogging\BehaviorTrace\Command\RecordBehaviorTraceCommand;
use Maatify\EventLogging\BehaviorTrace\Repository\BehaviorTraceWriterInterface;
use Maatify\EventLogging\BehaviorTrace\Service\BehaviorTraceRecorder;
use Maatify\EventLogging\DeliveryOperations\Command\RecordDeliveryOperationCommand;
use Maatify\EventLogging\DeliveryOperations\Repository\DeliveryOperationsWriterInterface;
use Maatify\EventLogging\DeliveryOperations\Service\DeliveryOperationsRecorder;
use Maatify\EventLogging\DiagnosticsTelemetry\Command\RecordDiagnosticsTelemetryCommand;
use Maatify\EventLogging\DiagnosticsTelemetry\Repository\DiagnosticsTelemetryWriterInterface;
use Maatify\EventLogging\DiagnosticsTelemetry\Service\DiagnosticsTelemetryRecorder;
use Maatify\EventLogging\SecuritySignals\Command\RecordSecuritySignalCommand;
use Maatify\EventLogging\SecuritySignals\Repository\SecuritySignalsWriterInterface;
use Maatify\EventLogging\SecuritySignals\Service\SecuritySignalsRecorder;
use ReflectionMethod;

/**
 * One event per domain with every field set. No two fields of an event hold the same value.
 *
 * Each field has the value that the host gives and the value that must be stored. Free text is one character longer
 * than the recorder keeps and, in the fail-open domains, contains an invalid byte.
 *
 * @phpstan-type Event array{recorder: class-string, command: class-string, writer: class-string, table: string, empty: string, fields: array<string, array{mixed, mixed}>}
 */
final class RecordedEvents
{
    private const string UUID = '0195F3B2-7c1e-7a40-8f00-1234567890ab';

    /**
     * @return iterable<string, Event>
     */
    public static function all(): iterable
    {
        yield 'AuthoritativeAudit' => [
            'recorder' => AuthoritativeAuditRecorder::class,
            'command' => RecordAuthoritativeAuditCommand::class,
            'writer' => AuthoritativeAuditOutboxWriterInterface::class,
            'table' => 'maa_event_logging_authoritative_audit_outbox',
            'empty' => '{}',
            'fields' => [
                ...self::texts(['action' => 128, 'targetType' => 64, 'correlationId' => 36], ''),
                'targetId' => [self::UUID, self::UUID],
                'riskLevel' => ['CRITICAL', 'CRITICAL'],
                'actorType' => ['ADMIN', 'ADMIN'],
                'actorId' => [12, '12'],
                'payload' => [['n' => 1], ['n' => 1]],
            ],
        ];
        yield from self::failOpen();
    }

    /**
     * @return iterable<string, Event>
     */
    public static function failOpen(): iterable
    {
        $request = ['correlationId' => 36, 'requestId' => 64, 'routeName' => 255, 'ipAddress' => 45, 'userAgent' => 512];
        $metadata = [['n' => 1], '{"n":1}'];

        yield 'AuditTrail' => [
            'recorder' => AuditTrailRecorder::class,
            'command' => RecordAuditTrailCommand::class,
            'writer' => AuditTrailWriterInterface::class,
            'table' => 'maa_event_logging_audit_trail',
            'empty' => '[]',
            'fields' => [
                ...self::texts([
                    'eventKey' => 255,
                    'entityType' => 64,
                    'subjectType' => 64,
                    'referrerRouteName' => 255,
                    'referrerHost' => 255,
                    ...$request,
                ]),
                'actorType' => ["\xFF" . str_repeat('A', 32), '?' . str_repeat('A', 31)],
                'actorId' => [11, '11'],
                'entityId' => [self::UUID, self::UUID],
                'subjectId' => [str_repeat('~', 64), str_repeat('~', 64)],
                'referrerPath' => ["/\xFF" . str_repeat('ع', 1023), '/?' . str_repeat('ع', 1022)],
                'metadata' => $metadata,
            ],
        ];
        yield 'SecuritySignals' => [
            'recorder' => SecuritySignalsRecorder::class,
            'command' => RecordSecuritySignalCommand::class,
            'writer' => SecuritySignalsWriterInterface::class,
            'table' => 'maa_event_logging_security_signals',
            'empty' => '[]',
            'fields' => [
                ...self::texts(['signalType' => 100, ...$request]),
                'severity' => ["\xFF" . str_repeat('S', 16), '?' . str_repeat('S', 15)],
                'actorType' => ["\xFF" . str_repeat('A', 32), '?' . str_repeat('A', 31)],
                'actorId' => [11, '11'],
                'metadata' => $metadata,
            ],
        ];
        yield 'BehaviorTrace' => [
            'recorder' => BehaviorTraceRecorder::class,
            'command' => RecordBehaviorTraceCommand::class,
            'writer' => BehaviorTraceWriterInterface::class,
            'table' => 'maa_event_logging_behavior_trace',
            'empty' => '{}',
            'fields' => [
                ...self::texts(['action' => 128, 'entityType' => 64, ...$request]),
                'actorType' => [str_repeat('A', 33), str_repeat('A', 32)],
                'actorId' => [11, '11'],
                'entityId' => [self::UUID, self::UUID],
                'metadata' => $metadata,
            ],
        ];
        yield 'DiagnosticsTelemetry' => [
            'recorder' => DiagnosticsTelemetryRecorder::class,
            'command' => RecordDiagnosticsTelemetryCommand::class,
            'writer' => DiagnosticsTelemetryWriterInterface::class,
            'table' => 'maa_event_logging_diagnostics_telemetry',
            'empty' => '{}',
            'fields' => [
                ...self::texts(['eventKey' => 255, ...$request]),
                'severity' => [str_repeat('S', 17), str_repeat('S', 16)],
                'actorType' => [str_repeat('A', 33), str_repeat('A', 32)],
                'actorId' => [11, '11'],
                'durationMs' => [12, 12],
                'metadata' => $metadata,
            ],
        ];
        $scheduled = new DateTimeImmutable('2030-01-02T03:04:05.000006+00:00');
        $completed = new DateTimeImmutable('2031-01-02T03:04:05.000006+00:00');
        yield 'DeliveryOperations' => [
            'recorder' => DeliveryOperationsRecorder::class,
            'command' => RecordDeliveryOperationCommand::class,
            'writer' => DeliveryOperationsWriterInterface::class,
            'table' => 'maa_event_logging_delivery_operations',
            'empty' => '{}',
            'fields' => [
                ...self::texts([
                    'channel' => 32,
                    'operationType' => 64,
                    'status' => 32,
                    'targetType' => 64,
                    'correlationId' => 36,
                    'requestId' => 64,
                    'provider' => 64,
                    'providerMessageId' => 128,
                    'errorCode' => 64,
                    'errorMessage' => 16383,
                ]),
                'actorType' => [str_repeat('A', 33), str_repeat('A', 32)],
                'attemptNo' => [11, 11],
                'actorId' => [12, '12'],
                'targetId' => [self::UUID, self::UUID],
                'scheduledAt' => [$scheduled, $scheduled],
                'completedAt' => [$completed, $completed],
                'metadata' => $metadata,
            ],
        ];
    }

    /**
     * The event with every field, without the fields that may be missing, and with "0" as each text.
     *
     * The risk level keeps its value, because only the listed ones are accepted.
     *
     * @param Event $event
     * @return array<string, array{given: array<string, mixed>, stored: array<string, mixed>}>
     */
    public static function variants(array $event): array
    {
        $given = $stored = $zeros = [];
        foreach ((new ReflectionMethod($event['command'], '__construct'))->getParameters() as $parameter) {
            $name = $parameter->getName();
            if (str_contains((string) $parameter->getType(), 'string') && $name !== 'riskLevel') {
                $zeros[$name] = '0';
            }
            if ($parameter->isOptional()) {
                $stored[$name] = $name === 'metadata' ? $event['empty'] : $parameter->getDefaultValue();
            } elseif ($parameter->allowsNull()) {
                $given[$name] = $stored[$name] = null;
            } else {
                [$given[$name], $stored[$name]] = $event['fields'][$name];
            }
        }

        return [
            'every field' => [
                'given' => array_map(static fn(array $field): mixed => $field[0], $event['fields']),
                'stored' => array_map(static fn(array $field): mixed => $field[1], $event['fields']),
            ],
            'missing fields' => ['given' => $given, 'stored' => $stored],
            'zero as text' => ['given' => [...$given, ...$zeros], 'stored' => [...$stored, ...$zeros]],
        ];
    }

    /**
     * Marks each text with its field name, so that a value in the wrong field is noticed.
     *
     * @param array<string, int> $limits Characters that the recorder keeps, by field.
     * @return array<string, array{string, string}>
     */
    private static function texts(array $limits, string $invalid = "\xFF"): array
    {
        $texts = [];
        foreach ($limits as $field => $limit) {
            $stored = ($invalid === '' ? '' : '?') . $field;
            $stored .= str_repeat('ع', $limit - strlen($stored));
            $texts[$field] = [($invalid === '' ? $stored : $invalid . substr($stored, 1)) . 'ع', $stored];
        }

        return $texts;
    }
}
