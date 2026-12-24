<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Support;

use Closure;

/**
 * Builds arrays that contain themselves. PHP reports the references differently once the variables of the function that
 * built them are gone, so tests need both forms.
 */
final class CyclicArrays
{
    /** @return array<string, mixed> */
    public static function direct(): array
    {
        $array = ['name' => 'root'];
        $array['self'] = &$array;

        return $array;
    }

    /** @return array<string, mixed> */
    public static function tree(): array
    {
        $tree = ['name' => 'root'];
        $tree['children'] = [['name' => 'leaf', 'parent' => &$tree]];

        return $tree;
    }

    /** @return array<string, mixed> */
    public static function mutual(): array
    {
        $first = [];
        $second = ['first' => &$first];
        $first['second'] = &$second;

        return $first;
    }

    /**
     * PHPUnit cannot print these arrays, so each case is a function that builds one.
     *
     * @return iterable<string, array{Closure(): array<array-key, mixed>}>
     */
    public static function all(): iterable
    {
        yield 'directly' => [self::direct(...)];
        yield 'through an ordinary array' => [self::tree(...)];
        yield 'through another array' => [self::mutual(...)];
        yield 'through many arrays' => [static fn(): array => LinkedArrays::create(30)];
        $live = ['name' => 'root'];
        $live['children'] = [['parent' => &$live]];
        yield 'with a live variable' => [static function () use (&$live): array {
            return $live;
        }];
    }
}
