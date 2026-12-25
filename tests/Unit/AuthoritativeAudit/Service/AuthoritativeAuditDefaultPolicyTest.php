<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\AuthoritativeAudit\Service;

use Closure;
use Maatify\EventLogging\AuthoritativeAudit\Enum\AuthoritativeAuditActorTypeInterface;
use Maatify\EventLogging\AuthoritativeAudit\Service\AuthoritativeAuditDefaultPolicy;
use Maatify\EventLogging\Tests\Support\CyclicArrays;
use Maatify\EventLogging\Tests\Support\SecretKeys;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

class AuthoritativeAuditDefaultPolicyTest extends TestCase
{
    private AuthoritativeAuditDefaultPolicy $policy;

    protected function setUp(): void
    {
        $this->policy = new AuthoritativeAuditDefaultPolicy();
    }

    public function testNormalizeActorTypeString(): void
    {
        $this->assertSame('ADMIN', $this->policy->normalizeActorType('admin'));
        $this->assertSame('UNKNOWN_TYPE', $this->policy->normalizeActorType('unknown_type'));
    }

    public function testNormalizeActorTypeInterface(): void
    {
        $mock = $this->createMock(AuthoritativeAuditActorTypeInterface::class);
        $mock->method('value')->willReturn('user');

        $this->assertSame('USER', $this->policy->normalizeActorType($mock));
    }

    public function testValidatePayloadWithoutSecrets(): void
    {
        $payload = [
            'key1' => 'value1',
            'nested' => [
                'key2' => 'value2',
            ],
        ];

        $this->assertTrue($this->policy->validatePayload($payload));
    }

    public function testValidatePayloadWithSecretsReturnsFalse(): void
    {
        $this->assertFalse($this->policy->validatePayload(['password' => '123']));
        $this->assertFalse($this->policy->validatePayload(['SECRET_KEY' => 'xyz']));
        $this->assertFalse($this->policy->validatePayload(['api_token' => 'abc']));
        $this->assertFalse($this->policy->validatePayload(['nested' => ['password' => '123']]));
    }

    /** @param Closure(): array<array-key, mixed> $create */
    #[DataProviderExternal(CyclicArrays::class, 'all')]
    public function testValidatePayloadRejectsAnArrayThatContainsItself(Closure $create): void
    {
        $this->assertFalse($this->policy->validatePayload($create()));
    }

    public function testValidatePayloadRejectsMoreLevelsThanMysqlCanStore(): void
    {
        $payload = [];
        for ($level = 1; $level < 100; $level++) {
            $payload = ['a' => $payload];
        }

        $this->assertTrue($this->policy->validatePayload($payload));
        $this->assertFalse($this->policy->validatePayload(['a' => $payload]));
    }

    public function testValidatePayloadFindsASecretBehindAReference(): void
    {
        $shared = ['token' => 'real'];

        $this->assertFalse($this->policy->validatePayload(['a' => ['name' => 'John'], 'b' => &$shared]));
    }

    #[DataProviderExternal(SecretKeys::class, 'secret')]
    public function testValidatePayloadRejectsOneTimeCodesAndSessionSecrets(string $key): void
    {
        foreach (['123456', 123456, ['value' => '123456']] as $value) {
            $this->assertFalse($this->policy->validatePayload([$key => $value]));
            $this->assertFalse($this->policy->validatePayload(['list' => [['data' => [$key => $value]]]]));
        }
    }

    #[DataProviderExternal(SecretKeys::class, 'harmless')]
    public function testValidatePayloadAcceptsKeysThatOnlyResembleASecret(string $key): void
    {
        $this->assertTrue($this->policy->validatePayload([$key => '123456']));
    }

    public function testValidatePayloadAcceptsAFlagAboutAOneTimeCodeOrSession(): void
    {
        $this->assertTrue($this->policy->validatePayload(['require_otp' => true, 'new_session' => false, 'pin' => null]));
        $this->assertFalse($this->policy->validatePayload(['password' => null]));
    }
}
