<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\DiagnosticsTelemetry\Service;

use Maatify\EventLogging\DiagnosticsTelemetry\Enum\DiagnosticsTelemetryActorTypeEnum;
use Maatify\EventLogging\DiagnosticsTelemetry\Enum\DiagnosticsTelemetryActorTypeInterface;
use Maatify\EventLogging\DiagnosticsTelemetry\Enum\DiagnosticsTelemetrySeverityEnum;
use Maatify\EventLogging\DiagnosticsTelemetry\Enum\DiagnosticsTelemetrySeverityInterface;
use Maatify\EventLogging\DiagnosticsTelemetry\Service\DiagnosticsTelemetryDefaultPolicy;
use PHPUnit\Framework\TestCase;

class DiagnosticsTelemetryDefaultPolicyTest extends TestCase
{
    private DiagnosticsTelemetryDefaultPolicy $policy;

    protected function setUp(): void
    {
        $this->policy = new DiagnosticsTelemetryDefaultPolicy();
    }

    public function testNormalizeActorTypeEnum(): void
    {
        $this->assertSame(
            DiagnosticsTelemetryActorTypeEnum::SYSTEM,
            $this->policy->normalizeActorType(DiagnosticsTelemetryActorTypeEnum::SYSTEM),
        );
    }

    public function testNormalizeActorTypeStringValidEnum(): void
    {
        $this->assertSame(
            DiagnosticsTelemetryActorTypeEnum::SYSTEM,
            $this->policy->normalizeActorType('system'),
        );
    }

    public function testNormalizeActorTypeStringAdHoc(): void
    {
        $result = $this->policy->normalizeActorType('custom_sys');

        $this->assertInstanceOf(DiagnosticsTelemetryActorTypeInterface::class, $result);
        $this->assertSame('CUSTOM_SYS', $result->value());
    }

    public function testNormalizeActorTypeEmptyReturnsAnonymous(): void
    {
        $this->assertSame(
            DiagnosticsTelemetryActorTypeEnum::ANONYMOUS,
            $this->policy->normalizeActorType(''),
        );
    }

    public function testNormalizeActorTypeTruncatesToMax32(): void
    {
        $this->assertSame(str_repeat('A', 32), $this->policy->normalizeActorType(str_repeat('a', 33))->value());
    }

    public function testNormalizeSeverityEnum(): void
    {
        $this->assertSame(
            DiagnosticsTelemetrySeverityEnum::ERROR,
            $this->policy->normalizeSeverity(DiagnosticsTelemetrySeverityEnum::ERROR),
        );
    }

    public function testNormalizeSeverityStringValidEnum(): void
    {
        $this->assertSame(
            DiagnosticsTelemetrySeverityEnum::WARNING,
            $this->policy->normalizeSeverity('warning'),
        );
    }

    public function testNormalizeSeverityStringAdHoc(): void
    {
        $result = $this->policy->normalizeSeverity('custom_sev');

        $this->assertInstanceOf(DiagnosticsTelemetrySeverityInterface::class, $result);
        $this->assertSame('CUSTOM_SEV', $result->value());
    }

    public function testNormalizeSeverityTruncatesToMax16(): void
    {
        $longSev = str_repeat('A', 20);
        $result = $this->policy->normalizeSeverity($longSev);

        $this->assertInstanceOf(DiagnosticsTelemetrySeverityInterface::class, $result);
        $this->assertSame(str_repeat('A', 16), $result->value());
    }

    public function testValidateMetadataSize(): void
    {
        $this->assertTrue($this->policy->validateMetadataSize('{"a":"b"}'));
        $this->assertTrue($this->policy->validateMetadataSize(str_repeat('a', 65536)));
        $this->assertFalse($this->policy->validateMetadataSize(str_repeat('a', 65537)));
    }

    public function testAHostSeverityThatFitsItsColumnIsReturnedAsIs(): void
    {
        $severity = $this->severity('Custom');

        $this->assertSame($severity, $this->policy->normalizeSeverity($severity));
    }

    public function testAHostSeverityLongerThanItsColumnIsCut(): void
    {
        $this->assertSame(str_repeat('ع', 16), $this->policy->normalizeSeverity($this->severity(str_repeat('ع', 20)))->value());
    }

    public function testInvalidUtf8InASeverityIsReplaced(): void
    {
        $this->assertSame('BAD?', $this->policy->normalizeSeverity("bad\xB1")->value());
        $this->assertSame('BAD?', $this->policy->normalizeSeverity($this->severity("BAD\xB1"))->value());
    }

    private function severity(string $value): DiagnosticsTelemetrySeverityInterface
    {
        return new class ($value) implements DiagnosticsTelemetrySeverityInterface {
            public function __construct(private readonly string $value) {}

            public function value(): string
            {
                return $this->value;
            }
        };
    }

    public function testNormalizeActorTypeReplacesEachCharacterOnce(): void
    {
        $this->assertSame('CAF_', $this->policy->normalizeActorType('Café')->value());
        $this->assertSame('A_B', $this->policy->normalizeActorType("a\xFFb")->value());
    }
}
