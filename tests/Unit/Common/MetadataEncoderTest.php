<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\Common;

use JsonException;
use JsonSerializable;
use Maatify\EventLogging\Common\MetadataEncoder;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class MetadataEncoderTest extends TestCase
{
    public function testAFailureOfAnObjectBecomesAJsonExceptionThatKeepsIt(): void
    {
        $failure = new RuntimeException('Not serializable');
        $value = new class ($failure) implements JsonSerializable {
            public function __construct(private readonly RuntimeException $failure) {}

            public function jsonSerialize(): never
            {
                throw $this->failure;
            }
        };

        try {
            MetadataEncoder::encode(['value' => $value]);
            $this->fail('Expected the failure of the object.');
        } catch (JsonException $exception) {
            $this->assertSame('Not serializable', $exception->getMessage());
            $this->assertSame($failure, $exception->getPrevious());
        }
    }

    public function testRejectsMoreLevelsThanMysqlCanStore(): void
    {
        $metadata = [];
        for ($level = 1; $level < 100; $level++) {
            $metadata = ['a' => $metadata];
        }
        $this->assertStringStartsWith('{"a":', MetadataEncoder::encode($metadata));

        $this->expectException(JsonException::class);
        MetadataEncoder::encode(['a' => $metadata]);
    }
}
