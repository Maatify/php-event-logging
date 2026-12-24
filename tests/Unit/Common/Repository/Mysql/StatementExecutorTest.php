<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Unit\Common\Repository\Mysql;

use Maatify\EventLogging\Common\Repository\Mysql\StatementExecutor;
use PDO;
use PDOException;
use PDOStatement;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(StatementExecutor::class)]
final class StatementExecutorTest extends TestCase
{
    public function testReturnsTheExecutedStatement(): void
    {
        $statement = $this->createMock(PDOStatement::class);
        $statement->expects($this->once())->method('execute')->with(['id' => 1])->willReturn(true);
        $pdo = $this->createMock(PDO::class);
        $pdo->method('prepare')->willReturn($statement);

        $this->assertSame($statement, StatementExecutor::execute($pdo, 'SELECT :id', ['id' => 1]));
    }

    public function testFalseFromPrepareBecomesAPdoException(): void
    {
        $pdo = $this->createMock(PDO::class);
        $pdo->method('prepare')->willReturn(false);
        $pdo->method('errorInfo')->willReturn(['42S02', 1146, 'Table is missing']);

        try {
            StatementExecutor::execute($pdo, 'SELECT 1', []);
            $this->fail('Expected a PDOException.');
        } catch (PDOException $exception) {
            $this->assertSame('Statement prepare failed: SQLSTATE[42S02] Table is missing', $exception->getMessage());
            $this->assertSame(['42S02', 1146, 'Table is missing'], $exception->errorInfo);
        }
    }

    public function testFalseFromExecuteBecomesAPdoException(): void
    {
        $statement = $this->createMock(PDOStatement::class);
        $statement->method('execute')->willReturn(false);
        $statement->method('errorInfo')->willReturn(['22001', 1406, 'Data too long']);
        $pdo = $this->createMock(PDO::class);
        $pdo->method('prepare')->willReturn($statement);

        $this->expectException(PDOException::class);
        $this->expectExceptionMessage('Statement execute failed: SQLSTATE[22001] Data too long');
        StatementExecutor::execute($pdo, 'SELECT 1', []);
    }
}
