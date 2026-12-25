<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\SecuritySignals\Service;

use Maatify\EventLogging\SecuritySignals\Enum\SecuritySignalActorTypeEnum;
use Maatify\EventLogging\SecuritySignals\Enum\SecuritySignalSeverityEnum;
use Maatify\EventLogging\SecuritySignals\Service\SecuritySignalsDefaultPolicy;
use PHPUnit\Framework\TestCase;

class SecuritySignalsDefaultPolicyTest extends TestCase
{
    private SecuritySignalsDefaultPolicy $policy;

    protected function setUp(): void
    {
        $this->policy = new SecuritySignalsDefaultPolicy();
    }

    public function testNormalizeActorTypeEnum(): void
    {
        $this->assertSame('ADMIN', $this->policy->normalizeActorType(SecuritySignalActorTypeEnum::ADMIN));
    }

    public function testNormalizeActorTypeStringValid(): void
    {
        $this->assertSame('USER', $this->policy->normalizeActorType('user'));
    }

    public function testNormalizeActorTypeStringInvalid(): void
    {
        $this->assertSame('CUSTOMER', $this->policy->normalizeActorType('customer'));
        $this->assertSame('ANONYMOUS', $this->policy->normalizeActorType(''));
        $this->assertSame('ANONYMOUS', $this->policy->normalizeActorType(' '));
    }

    public function testNormalizeSeverityEnum(): void
    {
        $this->assertSame('CRITICAL', $this->policy->normalizeSeverity(SecuritySignalSeverityEnum::CRITICAL));
    }

    public function testNormalizeSeverityStringValid(): void
    {
        $this->assertSame('WARNING', $this->policy->normalizeSeverity('warning'));
    }

    public function testNormalizeSeverityStringInvalid(): void
    {
        $this->assertSame('HIGH', $this->policy->normalizeSeverity('high'));
        $this->assertSame('INFO', $this->policy->normalizeSeverity(''));
        $this->assertSame('INFO', $this->policy->normalizeSeverity(' '));
    }

    public function testValidateMetadataSize(): void
    {
        $this->assertTrue($this->policy->validateMetadataSize('{"a":"b"}'));
        $this->assertTrue($this->policy->validateMetadataSize(str_repeat('a', 65535)));
        $this->assertFalse($this->policy->validateMetadataSize(str_repeat('a', 65536)));
    }
}
