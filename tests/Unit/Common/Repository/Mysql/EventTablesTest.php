<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\Common\Repository\Mysql;

use Maatify\EventLogging\Common\Repository\Mysql\EventTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Checks the SQL. The integration tests of the domains check the results. */
#[CoversClass(EventTables::class)]
final class EventTablesTest extends TestCase
{
    private const array PARAMS = [':a' => 1, 'b' => 'x'];
    private const string WHERE = ' WHERE a > :a AND b = :b';

    public function testOneTableIsReadWithoutAChange(): void
    {
        $tables = new EventTables('events', false);

        $this->assertSame(['SELECT id FROM events' . self::WHERE . ' LIMIT 5', self::PARAMS], $tables->select('id', self::WHERE, self::PARAMS, ' LIMIT 5'));
        $this->assertSame(['SELECT COUNT(*) FROM events' . self::WHERE, self::PARAMS], $tables->count(self::WHERE, self::PARAMS));
        $this->assertSame(['SELECT SUM(id) FROM events' . self::WHERE . ' GROUP BY a', self::PARAMS], $tables->aggregate('SUM(id)', 'id, a', self::WHERE, self::PARAMS, ' GROUP BY a'));
        $this->assertSame(['SELECT id FROM events' . self::WHERE, self::PARAMS], $tables->page('id', self::WHERE, self::PARAMS, 3, 50, 'ASC'));
    }

    public function testBothTablesAreLimitedBeforeTheyAreJoined(): void
    {
        $tables = new EventTables('events', true);
        $both = [':a' => 1, 'b' => 'x', ':a_archive' => 1, 'b_archive' => 'x'];
        $archived = ' WHERE a > :a_archive AND b = :b_archive';

        $this->assertSame([
            '(SELECT id FROM events' . self::WHERE . ' LIMIT 5) UNION ALL (SELECT id FROM events_archive' . $archived . ' LIMIT 5) LIMIT 5', $both,
        ], $tables->select('id', self::WHERE, self::PARAMS, ' LIMIT 5'));
        $this->assertSame([
            'SELECT (SELECT COUNT(*) FROM events' . self::WHERE . ') + (SELECT COUNT(*) FROM events_archive' . $archived . ')', $both,
        ], $tables->count(self::WHERE, self::PARAMS));
        $this->assertSame([
            'SELECT SUM(id) FROM ((SELECT id, a FROM events' . self::WHERE . ') UNION ALL (SELECT id, a FROM events_archive' . $archived . ')) AS all_events GROUP BY a', $both,
        ], $tables->aggregate('SUM(id)', 'id, a', self::WHERE, self::PARAMS, ' GROUP BY a'));
    }

    #[DataProvider('pages')]
    public function testAPageReadsEachTableUpToItsEnd(int|string|null $page, int|string|null $perPage, ?string $direction, string $order, int $limit): void
    {
        $end = " ORDER BY occurred_at $order, id DESC LIMIT $limit";

        $this->assertSame(
            ["SELECT id FROM ((SELECT id FROM events$end) UNION ALL (SELECT id FROM events_archive$end)$end) AS all_events", []],
            (new EventTables('events', true))->page('id', '', [], $page, $perPage, $direction),
        );
    }

    /** @return iterable<string, array{int|string|null, int|string|null, string|null, string, int}> */
    public static function pages(): iterable
    {
        yield 'defaults' => [null, null, null, 'DESC', 20];
        yield 'later page' => [3, 50, 'ASC', 'ASC', 150];
        yield 'text' => ["\0 3", "\0 50\n", 'DESC', 'DESC', 150];
        yield 'fewer than the default' => [2, 5, null, 'DESC', 40];
        yield 'more than the maximum' => [2, 999, null, 'DESC', 400];
        yield 'invalid' => [-4, 'x', null, 'DESC', 20];
        yield 'larger than any table' => [PHP_INT_MAX, 200, null, 'DESC', intdiv(PHP_INT_MAX, 200) * 200];
    }
}
