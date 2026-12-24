<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Support;

/** Builds arrays that all refer to each other. */
final class LinkedArrays
{
    /** @return array<int, array<string, mixed>> */
    public static function create(int $count): array
    {
        /** @var array<int, array<string, mixed>> $arrays */
        $arrays = array_fill(0, $count, []);
        for ($from = 0; $from < $count; $from++) {
            $links = [];
            for ($to = 0; $to < $count; $to++) {
                $links["array$to"] = &$arrays[$to];
            }
            $arrays[$from] = $links;
            unset($links);
        }

        return $arrays;
    }
}
