<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Support;

/** Builds arrays that all refer to each other. */
final class LinkedArrays
{
    /**
     * @param array<string, mixed> $extra Added to the last array.
     * @return array<int, array<string, mixed>>
     */
    public static function create(int $count, array $extra = []): array
    {
        /** @var array<int, array<string, mixed>> $arrays */
        $arrays = array_fill(0, $count, []);
        for ($from = 0; $from < $count; $from++) {
            $links = [];
            for ($to = 0; $to < $count; $to++) {
                $links["array$to"] = &$arrays[$to];
            }
            $arrays[$from] = $from === $count - 1 ? [...$links, ...$extra] : $links;
            unset($links);
        }

        return $arrays;
    }
}
