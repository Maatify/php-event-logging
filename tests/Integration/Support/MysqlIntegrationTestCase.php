<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Integration\Support;

use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Gives each test a connection and new, empty tables from the shipped schema files, and drops all package tables after it.
 *
 * The connection emulates prepared statements. A test that needs native ones must open its own connection.
 */
abstract class MysqlIntegrationTestCase extends TestCase
{
    protected ?PDO $pdo = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pdo = MysqlTestDatabase::connect([PDO::ATTR_EMULATE_PREPARES => true]);

        $this->setUpSchema();
    }

    protected function tearDown(): void
    {
        if ($this->pdo !== null) {
            MysqlTestDatabase::dropTables($this->pdo);
        }
        $this->pdo = null;
        parent::tearDown();
    }

    abstract protected function getDomainSchemaFile(): string;

    /** @return list<string> */
    protected function getDomainSchemaFiles(): array
    {
        return [$this->getDomainSchemaFile()];
    }

    /**
     * @return array<int, string>
     */
    abstract protected function getTableNames(): array;

    protected function setUpSchema(): void
    {
        if ($this->pdo === null) {
            return;
        }

        $sql = '';
        foreach ($this->getDomainSchemaFiles() as $schemaFile) {
            $contents = file_get_contents(__DIR__ . '/../../../' . $schemaFile);
            if ($contents === false) {
                throw new RuntimeException('Schema file cannot be read: ' . $schemaFile);
            }
            $sql .= $contents . "\n";
        }

        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 0');

        $tables = array_reverse($this->getTableNames());
        foreach ($tables as $table) {
            $this->pdo->exec("DROP TABLE IF EXISTS `$table`");
        }

        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

        $statements = [];
        $current = '';
        $lines = explode("\n", $sql);
        foreach ($lines as $line) {
            if (str_starts_with(trim($line), '--')) {
                continue;
            } // Skip full line comments
            $current .= $line . "\n";
            if (str_ends_with(trim($line), ';')) {
                $statements[] = trim($current);
                $current = '';
            }
        }

        foreach ($statements as $stmt) {
            if ($stmt !== '') {
                $this->pdo->exec($stmt);
            }
        }
    }
}
