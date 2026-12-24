<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\Common;

use DateTimeImmutable;
use JsonException;
use JsonSerializable;
use Maatify\EventLogging\Common\MetadataEncoder;
use Maatify\EventLogging\Tests\Support\SingleUseMetadata;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;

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

    public function testReplacesObjectsWithWhatTheyEncodeTo(): void
    {
        $metadata = [
            'plain' => ['a' => 1.5, 'b' => null],
            'object' => new SingleUseMetadata(['list' => [1, 2], 'empty' => new stdClass(), 'keys' => (object) ['0' => 'zero', '1' => 'one']]),
            'date' => new DateTimeImmutable('2024-01-01T00:00:00+00:00'),
            'nested' => ['object' => new SingleUseMetadata('text')],
            'private' => new SingleUseMetadata(["\0*\0name" => 'value']),
        ];

        $plain = MetadataEncoder::plain($metadata);

        $expected = '{"plain":{"a":1.5,"b":null},"object":{"list":[1,2],"empty":{},"keys":{"0":"zero","1":"one"}},'
            . '"date":{"date":"2024-01-01 00:00:00.000000","timezone_type":1,"timezone":"+00:00"},"nested":{"object":"text"},'
            . '"private":{"\u0000*\u0000name":"value"}}';
        $this->assertSame([$expected, $expected], [MetadataEncoder::encode($plain), MetadataEncoder::encode($plain)]);
    }

    public function testPlainDoesNotChangeVariablesOfTheCaller(): void
    {
        $object = new SingleUseMetadata('text');

        $this->assertSame(['value' => 'text'], MetadataEncoder::plain(['value' => &$object]));
        $this->assertInstanceOf(SingleUseMetadata::class, $object);
    }
}
