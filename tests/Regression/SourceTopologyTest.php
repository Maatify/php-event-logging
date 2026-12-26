<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Regression;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/** Keeps src/ in the Multi Capability topology recorded by EL-DEC-002. */
final class SourceTopologyTest extends TestCase
{
    private const array CAPABILITIES = [
        'AuditTrail', 'AuthoritativeAudit', 'BehaviorTrace', 'DeliveryOperations', 'DiagnosticsTelemetry',
        'SecuritySignals',
    ];

    private const array PACKAGE_WIDE = ['Adapter', 'Common', 'Exception', 'Facade', 'Factory'];

    private const array RESPONSIBILITIES = [
        'Builder', 'Command', 'Criteria', 'DTO', 'Enum', 'Exception', 'Factory', 'Mapper', 'Repository',
        'Repository/Mysql', 'Service',
    ];

    public function testThePackageReferenceDeclaresTheTopology(): void
    {
        $reference = (string) file_get_contents(__DIR__ . '/../../EVENT_LOGGING_PACKAGE_REFERENCE.md');

        $this->assertSame(1, preg_match_all('/^Source Topology: (.+)$/m', $reference, $topology));
        $this->assertSame(['Multi Capability'], $topology[1]);
        $this->assertSame(1, preg_match('/^Capabilities:\n((?:- \w+\n)+)/m', $reference, $match));

        $declared = explode("\n- ", substr(trim($match[1] ?? ''), 2));
        sort($declared);
        $this->assertSame(self::CAPABILITIES, $declared);
    }

    public function testEverySourceDirectoryBelongsToTheTopology(): void
    {
        $allowed = [...self::PACKAGE_WIDE, 'Common/DTO', 'Common/Enum', 'Common/Repository/Mysql'];
        foreach (self::CAPABILITIES as $capability) {
            foreach (self::RESPONSIBILITIES as $responsibility) {
                $allowed[] = "{$capability}/{$responsibility}";
            }
        }
        sort($allowed);

        $this->assertSame($allowed, $this->directoriesWithPhpFiles());
    }

    public function testRetiredPaginationClassesAreAbsentFromEveryDirectory(): void
    {
        $retired = '/^(?:' . implode('|', self::CAPABILITIES) . ')'
            . '(?:QueryCursorDTO|QueryPageDTO|PaginatedQueryInterface|PaginatedQueryService)\.php$/';
        $root = (string) realpath(__DIR__ . '/../../src');

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root)) as $file) {
            $this->assertInstanceOf(SplFileInfo::class, $file);
            $this->assertDoesNotMatchRegularExpression($retired, $file->getFilename(), $file->getPathname());
        }
    }

    /** @return list<string> */
    private function directoriesWithPhpFiles(): array
    {
        $root = (string) realpath(__DIR__ . '/../../src');
        $directories = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root)) as $file) {
            if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
                $directories[str_replace('\\', '/', substr($file->getPath(), strlen($root) + 1))] = true;
            }
        }

        $directories = array_keys($directories);
        sort($directories);

        return $directories;
    }
}
