<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\Common;

use Maatify\EventLogging\Common\UrlSanitizer;
use Maatify\EventLogging\Tests\Support\SecretKeys;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

class UrlSanitizerTest extends TestCase
{
    public function testSanitizesSensitiveQueryString(): void
    {
        $url = 'https://example.com/api?user=john&token=secret123&signature=abc';
        $sanitized = UrlSanitizer::sanitize($url);

        $this->assertStringContainsString('user=john', $sanitized);
        $this->assertStringContainsString('token=%5Bredacted%5D', $sanitized);
        $this->assertStringContainsString('signature=%5Bredacted%5D', $sanitized);
    }

    public function testNoQueryString(): void
    {
        $url = 'https://example.com/api';
        $sanitized = UrlSanitizer::sanitize($url);

        $this->assertSame($url, $sanitized);
    }

    public function testCustomSensitiveKeys(): void
    {
        $url = 'https://example.com/api?token=secret123&custom_secret=hide_me';
        $sanitized = UrlSanitizer::sanitize($url, ['custom_secret']);

        $this->assertStringContainsString('token=secret123', $sanitized);
        $this->assertStringContainsString('custom_secret=%5Bredacted%5D', $sanitized);
    }

    public function testSanitizePathReturnsPathOnlyWithoutQueryOrFragment(): void
    {
        $sanitized = UrlSanitizer::sanitizePath(
            'https://example.com/reset/token/abc123?next=/dashboard#fragment',
        );

        $this->assertSame('/reset/token/[redacted]', $sanitized);
    }

    public function testSanitizePathPreservesPathOnlyInputAndMasksSensitiveValue(): void
    {
        $this->assertSame(
            '/account/password/[redacted]/profile',
            UrlSanitizer::sanitizePath('/account/password/s3cret/profile'),
        );
    }

    public function testSanitizePathMasksSensitiveMarkersCaseInsensitively(): void
    {
        $sanitized = UrlSanitizer::sanitizePath('/download/SIGNATURE/abc/Secret/value');

        $this->assertSame('/download/SIGNATURE/[redacted]/Secret/[redacted]', $sanitized);
    }

    public function testSanitizePathDoesNotCorruptNonSensitivePaths(): void
    {
        $this->assertSame('/public/keynote/abc123', UrlSanitizer::sanitizePath('/public/keynote/abc123'));
    }

    public function testSanitizePathFailsSafelyForMalformedInput(): void
    {
        $malformed = 'http://?password=leaked#fragment';
        $sanitized = UrlSanitizer::sanitizePath($malformed);

        $this->assertSame('[redacted]', $sanitized);
        $this->assertStringNotContainsString('leaked', $sanitized);
        $this->assertStringNotContainsString('?', $sanitized);
        $this->assertStringNotContainsString('#', $sanitized);
    }

    public function testSanitizeRedactsNestedKeysCredentialsAndFragments(): void
    {
        $this->assertSame(
            'https://[redacted]@host.test/p?a%5Btoken%5D=%5Bredacted%5D&b=1',
            UrlSanitizer::sanitize('https://user:pass@host.test/p?a[token]=abc&b=1#access=xyz'),
        );
        $this->assertSame('https://host.test/p', UrlSanitizer::sanitize('https://host.test/p#token=abc'));
    }

    public function testSanitizeRedactsAUrlThatCannotBeParsed(): void
    {
        $this->assertSame('[redacted]', UrlSanitizer::sanitize('http:///path?token=abc'));
    }

    public function testABlankCustomKeyMatchesNothing(): void
    {
        $this->assertSame('/reset/token-abc', UrlSanitizer::sanitizePath('/reset/token-abc', ['', ' ']));
    }

    #[DataProvider('sensitiveUrls')]
    public function testFindsASecretHoweverTheUrlIsWritten(string $url, string $expected): void
    {
        $this->assertSame($expected, UrlSanitizer::sanitize($url, ['token', 'api.pin', 'user_pin']));
    }

    /** @return iterable<string, array{string, string}> */
    public static function sensitiveUrls(): iterable
    {
        yield 'part with a dot' => ['https://h/?api.pin=1', 'https://h/?api.pin=%5Bredacted%5D'];
        yield 'key that PHP reads with an underscore' => ['https://h/?user.pin=1&user+pin=2&user[pin=3', 'https://h/?user.pin=%5Bredacted%5D&user+pin=%5Bredacted%5D&user%5Bpin=%5Bredacted%5D'];
        yield 'nested key that matches with an underscore' => ['https://h/?user[pin]=1', 'https://h/?user%5Bpin%5D=%5Bredacted%5D'];
        yield 'encoded key in other letter case' => ['https://h/?%54OKEN=1&API.PIN=2&USER.PIN=3', 'https://h/?TOKEN=%5Bredacted%5D&API.PIN=%5Bredacted%5D&USER.PIN=%5Bredacted%5D'];
        yield 'repeated key' => ['https://h/?token=1&token=2', 'https://h/?token=%5Bredacted%5D&token=%5Bredacted%5D'];
        yield 'value with an equals sign' => ['https://h/?token=1=2', 'https://h/?token=%5Bredacted%5D'];
        yield 'deep key' => ['https://h/?a' . str_repeat('[b]', 150) . '[token]=1', 'https://h/?a' . str_repeat('%5Bb%5D', 150) . '%5Btoken%5D=%5Bredacted%5D'];
        yield 'password with an at sign' => ['https://u:p@ss@h/', 'https://[redacted]@h/'];
        yield 'user without a password' => ['https://secret@h/', 'https://[redacted]@h/'];
    }

    public function testKeepsEveryOtherParameter(): void
    {
        $this->assertSame(
            'https://h/p?a.b=2&a_b=3&id=1&id=2&x%5B%5D=c%3Dd&empty=&bare=&s=1+2',
            UrlSanitizer::sanitize('https://h/p?a.b=2&a_b=3&id=1&id=2&&x[]=c=d&empty=&bare&s=1%202'),
        );
        $this->assertSame('https://h/p', UrlSanitizer::sanitize('https://h/p?'));

        $query = implode('&', array_map(static fn(int $number): string => "p$number=1", range(1, 1500)));
        $this->assertSame("https://h/?$query", UrlSanitizer::sanitize("https://h/?$query"));
    }

    #[DataProvider('separators')]
    public function testFindsASecretBehindEverySeparatorOfTheHost(string $separators): void
    {
        // `ini_set()` cannot change this setting.
        $script = 'require $argv[1]; echo ' . UrlSanitizer::class . '::sanitize("https://h/?a=1;token=2&b=3&token=4");';
        $process = proc_open(
            [PHP_BINARY, '-d', "arg_separator.input=\"$separators\"", '-r', $script, dirname(__DIR__, 3) . '/vendor/autoload.php'],
            [1 => ['pipe', 'w']],
            $pipes,
        );
        $this->assertIsResource($process);
        $output = stream_get_contents($pipes[1]);

        $this->assertSame(0, proc_close($process));
        $this->assertSame('https://h/?a=1&token=%5Bredacted%5D&b=3&token=%5Bredacted%5D', $output);
    }

    /** @return iterable<string, array{string}> */
    public static function separators(): iterable
    {
        yield 'semicolon and ampersand' => [';&'];
        yield 'only semicolon' => [';'];
        yield 'characters with a meaning in a pattern' => ['^]-/;'];
    }

    public function testSanitizePathFindsAnEncodedMarker(): void
    {
        $this->assertSame('/reset%2Dtoken/[redacted]', UrlSanitizer::sanitizePath('/reset%2Dtoken/abc'));
    }

    #[DataProviderExternal(SecretKeys::class, 'secret')]
    public function testRedactsOneTimeCodesAndSessionSecrets(string $key): void
    {
        $this->assertSame(
            'https://h/?a=1&' . urlencode($key) . '=%5Bredacted%5D&' . urlencode("user[$key][]") . '=%5Bredacted%5D',
            UrlSanitizer::sanitize("https://h/?a=1&$key=123456&user[$key][]=123456"),
        );
        $this->assertSame('https://h/?' . urlencode($key . '[value]') . '=%5Bredacted%5D', UrlSanitizer::sanitize("https://h/?{$key}[value]=1"));
        $this->assertSame("/a/$key/[redacted]/b", UrlSanitizer::sanitizePath("/a/$key/123456/b"));
        $this->assertSame('/a/' . urlencode("$key ") . '/[redacted]', UrlSanitizer::sanitizePath('/a/' . urlencode("$key ") . '/123456'));
    }

    #[DataProviderExternal(SecretKeys::class, 'harmless')]
    public function testKeepsNamesThatOnlyResembleASecret(string $key): void
    {
        $this->assertSame("https://h/?$key=123456", UrlSanitizer::sanitize("https://h/?$key=123456"));
        $this->assertSame("/$key/123456", UrlSanitizer::sanitizePath("/$key/123456"));
    }

    public function testFindsAnEncodedNameOfAOneTimeCodeInAPath(): void
    {
        $this->assertSame('/%6Ftp/[redacted]', UrlSanitizer::sanitizePath('/%6Ftp/123456'));
    }

    public function testACustomListReplacesEveryDefaultRule(): void
    {
        $this->assertSame('https://h/?otp=1&color=%5Bredacted%5D', UrlSanitizer::sanitize('https://h/?otp=1&color=red', ['color']));
        $this->assertSame('/otp/1/color/[redacted]', UrlSanitizer::sanitizePath('/otp/1/color/red', ['color']));
    }
}
