<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\Common;

use Maatify\EventLogging\Common\MetadataSanitizer;
use Maatify\EventLogging\Tests\Support\LinkedArrays;
use PHPUnit\Framework\TestCase;

class MetadataSanitizerTest extends TestCase
{
    public function testSanitizesSensitiveKeys(): void
    {
        $metadata = [
            'public_info' => 'visible',
            'password' => 'secret123',
            'api_token' => 'abc',
            'secret_key' => 'xyz',
            'authorization' => 'Bearer token',
            'session_cookie' => 'val',
        ];

        $sanitized = MetadataSanitizer::sanitize($metadata);

        $this->assertSame('visible', $sanitized['public_info']);
        $this->assertSame('[redacted]', $sanitized['password']);
        $this->assertSame('[redacted]', $sanitized['api_token']);
        $this->assertSame('[redacted]', $sanitized['secret_key']);
        $this->assertSame('[redacted]', $sanitized['authorization']);
        $this->assertSame('[redacted]', $sanitized['session_cookie']);
    }

    public function testSanitizesNestedArrays(): void
    {
        $metadata = [
            'user' => [
                'name' => 'John',
                'password' => 'secret123',
            ],
        ];

        $sanitized = MetadataSanitizer::sanitize($metadata);

        $user = $sanitized['user'];
        if (!is_array($user)) {
            self::fail('Expected sanitized user metadata to remain an array.');
        }

        $this->assertSame('John', $user['name'] ?? null);
        $this->assertSame('[redacted]', $user['password'] ?? null);
    }

    public function testPreservesNumericKeysAndShapeWithoutMutatingOriginal(): void
    {
        $metadata = [
            0 => ['visible' => 'first', 'password' => 'secret-one'],
            1 => ['visible' => 'second', 'nested' => ['token' => 'secret-two']],
            'items' => ['one', 'two'],
        ];

        $sanitized = MetadataSanitizer::sanitize($metadata);

        $this->assertSame([
            0 => ['visible' => 'first', 'password' => '[redacted]'],
            1 => ['visible' => 'second', 'nested' => ['token' => '[redacted]']],
            'items' => ['one', 'two'],
        ], $sanitized);
        $this->assertSame([0, 1, 'items'], array_keys($sanitized));
        $this->assertSame('secret-one', $metadata[0]['password']);
        $this->assertSame('secret-two', $metadata[1]['nested']['token']);
    }

    public function testCustomSensitiveKeys(): void
    {
        $metadata = [
            'password' => 'secret123',
            'custom_secret' => 'hide_me',
        ];

        $sanitized = MetadataSanitizer::sanitize($metadata, ['custom_secret']);

        // 'password' is not in the custom list, so it shouldn't be redacted
        $this->assertSame('secret123', $sanitized['password']);
        $this->assertSame('[redacted]', $sanitized['custom_secret']);
    }

    public function testDoesNotChangeVariablesOfTheCallerThroughReferences(): void
    {
        $password = 'real';
        $user = ['token' => 'real', 'name' => 'John'];

        $sanitized = MetadataSanitizer::sanitize(['password' => &$password, 'user' => &$user]);

        $this->assertSame(['password' => '[redacted]', 'user' => ['token' => '[redacted]', 'name' => 'John']], $sanitized);
        $this->assertSame('real', $password);
        $this->assertSame(['token' => 'real', 'name' => 'John'], $user);
    }

    public function testRedactsAnArrayWhereItContainsItself(): void
    {
        $metadata = ['name' => 'John', 'token' => 'real'];
        $metadata['self'] = &$metadata;

        $this->assertSame(
            '{"name":"John","token":"[redacted]","self":{"name":"John","token":"[redacted]","self":"[redacted]"}}',
            json_encode(MetadataSanitizer::sanitize($metadata), JSON_THROW_ON_ERROR),
        );
    }

    public function testKeepsAnArrayThatIsReferencedTwiceWithoutRepeatingItself(): void
    {
        $shared = ['name' => 'John'];

        $this->assertSame(
            ['a' => ['name' => 'John'], 'b' => ['name' => 'John']],
            MetadataSanitizer::sanitize(['a' => &$shared, 'b' => &$shared]),
        );
    }

    public function testRedactsACycleThatPassesThroughAnOrdinaryArray(): void
    {
        $tree = ['name' => 'root'];
        $tree['children'] = [['name' => 'leaf', 'parent' => &$tree]];

        $this->assertSame(
            '{"name":"root","children":[{"name":"leaf","parent":{"name":"root","children":[{"name":"leaf","parent":"[redacted]"}]}}]}',
            json_encode(MetadataSanitizer::sanitize($tree), JSON_THROW_ON_ERROR),
        );
    }

    public function testStopsCopyingArraysThatReferToEachOther(): void
    {
        $size = count(MetadataSanitizer::sanitize(LinkedArrays::create(30)), COUNT_RECURSIVE);

        $this->assertGreaterThan(99_000, $size);
        $this->assertLessThan(101_000, $size);
    }

    public function testKeepsMetadataWithinTheLimitAndNeverCutsPlainValues(): void
    {
        $rows = array_fill(0, 50_000, ['x']);
        $this->assertSame($rows, MetadataSanitizer::sanitize($rows));

        $values = array_fill(0, 99_999, 1);
        $this->assertSame([...$values, ['x']], MetadataSanitizer::sanitize([...$values, ['x']]));
        $this->assertSame([...$values, 1, '[redacted]', 1], MetadataSanitizer::sanitize([...$values, 1, ['x'], 1]));
    }
}
