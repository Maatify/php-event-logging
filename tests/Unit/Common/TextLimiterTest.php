<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\Common;

use Maatify\EventLogging\BehaviorTrace\Service\BehaviorTraceDefaultPolicy;
use Maatify\EventLogging\Common\TextLimiter;
use Maatify\EventLogging\DiagnosticsTelemetry\Service\DiagnosticsTelemetryDefaultPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TextLimiterTest extends TestCase
{
    #[DataProvider('hostSettings')]
    public function testInvalidUtf8IsReplacedWhateverTheHostSettingIs(int|string $setting): void
    {
        $previous = mb_substitute_character();
        mb_substitute_character($setting);

        try {
            $this->assertSame('a?b', TextLimiter::limit("a\xFFb", 10));
            $this->assertSame('a?', TextLimiter::limit("a\xFFb", 2));
            $this->assertSame('عa', TextLimiter::limit('عab', 2));
            $this->assertSame('_', (new BehaviorTraceDefaultPolicy())->normalizeActorType("\xFF")->value());
            $this->assertSame('_', (new DiagnosticsTelemetryDefaultPolicy())->normalizeActorType("\xFF")->value());
            $this->assertSame($setting, mb_substitute_character());
        } finally {
            mb_substitute_character($previous);
        }
    }

    /** @return iterable<string, array{int|string}> */
    public static function hostSettings(): iterable
    {
        yield 'PHP default' => [0x3F];
        yield 'removes the character' => ['none'];
        yield 'writes its code' => ['long'];
        yield 'another character' => [0xFFFD];
    }
}
