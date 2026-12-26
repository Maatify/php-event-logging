<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Regression;

use Maatify\EventLogging\AuthoritativeAudit\Factory\AuthoritativeAuditFactory;
use Maatify\EventLogging\Facade\EventLoggingProvider;
use Maatify\EventLogging\Facade\EventReadingProvider;
use Maatify\EventLogging\Factory\EventLoggingProviderFactory;
use Maatify\EventLogging\Tests\Support\RecordedEvents;
use Maatify\Exceptions\Exception\System\SystemMaatifyException;
use Maatify\SharedCommon\Contracts\ClockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RecursiveRegexIterator;
use ReflectionClass;
use ReflectionMethod;
use RegexIterator;

class ArchitectureTest extends TestCase
{
    /** @return array<int, string> */
    private function getSrcFiles(): array
    {
        $directory = new RecursiveDirectoryIterator(__DIR__ . '/../../src');
        $iterator = new RecursiveIteratorIterator($directory);
        $regex = new RegexIterator($iterator, '/^.+\.php$/i', RecursiveRegexIterator::GET_MATCH);

        $files = [];
        foreach ($regex as $file) {
            if (is_array($file) && isset($file[0]) && is_string($file[0])) {
                $files[] = $file[0];
            }
        }
        return $files;
    }

    /** @return array<int, string> */
    private function getSqlFiles(): array
    {
        $directory = new RecursiveDirectoryIterator(__DIR__ . '/../../');
        $iterator = new RecursiveIteratorIterator($directory);
        $regex = new RegexIterator($iterator, '/^.+\.sql$/i', RecursiveRegexIterator::GET_MATCH);

        $files = [];
        foreach ($regex as $file) {
            if (is_array($file) && isset($file[0]) && is_string($file[0])) {
                if (str_contains($file[0], '/schema/')) {
                    $files[] = $file[0];
                }
            }
        }
        return $files;
    }

    public function testGenericAbstractionPrevention(): void
    {
        $bannedClasses = [
            'GenericLogger',
            'GenericRecorder',
            'GenericLogDTO',
            'GenericReader',
            'GenericQueryRepository',
            'GenericRepository',
            'GenericLogRepository',
            'GenericLogFactory',
            'GenericLogProvider',
        ];

        foreach ($this->getSrcFiles() as $file) {
            $filename = basename($file);
            foreach ($bannedClasses as $bannedClass) {
                $this->assertStringNotContainsStringIgnoringCase(
                    $bannedClass,
                    $filename,
                    "File $filename contains banned generic abstraction name $bannedClass",
                );
            }

            $content = (string) file_get_contents((string) $file);
            foreach ($bannedClasses as $bannedClass) {
                $this->assertDoesNotMatchRegularExpression(
                    '/\bclass\s+' . preg_quote($bannedClass, '/') . '\b/i',
                    $content,
                    "File $file declares banned class $bannedClass",
                );
                $this->assertDoesNotMatchRegularExpression(
                    '/\binterface\s+' . preg_quote($bannedClass, '/') . '\b/i',
                    $content,
                    "File $file declares banned interface $bannedClass",
                );
            }
        }

        $bannedTables = [
            'generic_log',
            'generic_logs',
        ];

        foreach ($this->getSqlFiles() as $file) {
            $content = (string) file_get_contents((string) $file);
            foreach ($bannedTables as $bannedTable) {
                $this->assertDoesNotMatchRegularExpression(
                    '/\bTABLE\s+(IF\s+NOT\s+EXISTS\s+)?`?' . preg_quote($bannedTable, '/') . '`?\b/i',
                    $content,
                    "SQL file $file contains banned generic table name $bannedTable",
                );
            }
            $this->assertDoesNotMatchRegularExpression(
                '/\bTABLE\s+(IF\s+NOT\s+EXISTS\s+)?`?event_logs`?\b/i',
                $content,
                "SQL file $file contains banned catch-all event_logs table",
            );
            $this->assertDoesNotMatchRegularExpression(
                '/\bTABLE\s+(IF\s+NOT\s+EXISTS\s+)?`?logs`?\b/i',
                $content,
                "SQL file $file contains banned catch-all logs table",
            );
        }
    }

    public function testNoHostAppNamespaceLeakage(): void
    {
        $bannedNamespaces = [
            'App\\\\',
            'Athar\\\\',
            'AtharAdmin\\\\',
            'EP4N\\\\',
            'Maatify\\\\Admin',
            'Maatify\\\\Athar',
        ];

        foreach ($this->getSrcFiles() as $file) {
            $content = (string) file_get_contents((string) $file);
            $code = $this->stripComments($content);
            foreach ($bannedNamespaces as $bannedNamespace) {
                $this->assertStringNotContainsString(
                    stripslashes($bannedNamespace),
                    $code,
                    "File $file leaks host application namespace: " . stripslashes($bannedNamespace),
                );
            }
        }
    }

    public function testNoFrameworkBindingsInSrc(): void
    {
        $bannedFrameworks = [
            'Slim\\',
            'Laravel\\',
            'Illuminate\\',
            'Symfony\\',
            'DI\\', // PHP-DI
            'Psr\\Http\\Message',
        ];

        $bannedTerms = [
            'route',
            'controller',
            'middleware',
        ];

        foreach ($this->getSrcFiles() as $file) {
            $content = (string) file_get_contents((string) $file);
            $code = $this->stripComments($content);

            // Remove 'routeName' to avoid false positives
            $code = str_ireplace('routeName', '', $code);

            foreach ($bannedFrameworks as $framework) {
                $this->assertStringNotContainsString(
                    $framework,
                    $code,
                    "File $file contains framework binding: " . $framework,
                );
            }

            foreach ($bannedTerms as $term) {
                $this->assertDoesNotMatchRegularExpression(
                    '/\b' . preg_quote($term, '/') . '\b/i',
                    $code,
                    "File $file contains banned framework term: $term",
                );
            }
        }
    }

    public function testNoRoutesControllersMiddlewareAdminUI(): void
    {
        $bannedTerms = [
            'Controller',
            'Middleware',
            'Route',
            'Routes',
            'AdminController',
            'AdminDashboard',
            'View',
            'Template',
            'Blade',
            'Twig',
        ];

        foreach ($this->getSrcFiles() as $file) {
            $filename = basename($file, '.php');
            $filename = str_ireplace('ViewDTO', '', $filename);

            foreach ($bannedTerms as $term) {
                $this->assertStringNotContainsStringIgnoringCase(
                    $term,
                    $filename,
                    "Filename $file contains banned UI/routing term: $term",
                );
            }

            $content = (string) file_get_contents((string) $file);
            $code = $this->stripComments($content);

            $code = str_ireplace('routeName', '', $code);
            $code = str_ireplace('route_name', '', $code);
            $code = str_ireplace('ViewDTO', '', $code);

            foreach ($bannedTerms as $term) {
                $this->assertDoesNotMatchRegularExpression(
                    '/(?<![a-zA-Z])' . preg_quote($term, '/') . '(?![a-zA-Z])/i',
                    $code,
                    "File $file contains banned UI/routing term in code: $term",
                );
            }
        }
    }

    public function testComposerDependencyBoundaries(): void
    {
        $composerJsonPath = __DIR__ . '/../../composer.json';
        $this->assertFileExists($composerJsonPath);

        $composerData = json_decode((string) file_get_contents($composerJsonPath), true);
        $this->assertIsArray($composerData, "composer.json must be valid JSON array/object");

        $this->assertEquals('maatify/php-event-logging', $composerData['name'] ?? null);
        $this->assertEquals('library', $composerData['type'] ?? null);
        $this->assertEquals('proprietary', $composerData['license'] ?? null);

        /** @var array<string, mixed> $autoload */
        $autoload = $composerData['autoload'] ?? [];
        $this->assertArrayHasKey('psr-4', $autoload);
        /** @var array<string, string> $psr4 */
        $psr4 = $autoload['psr-4'] ?? [];
        $this->assertArrayHasKey('Maatify\\EventLogging\\', $psr4);
        $this->assertEquals('src/', $psr4['Maatify\\EventLogging\\'] ?? null);

        /** @var array<string, string> $require */
        $require = $composerData['require'] ?? [];
        $this->assertSame('^1.0', $require['maatify/exceptions'] ?? null);
        $this->assertSame('^1.0', $require['maatify/shared-common'] ?? null);

        $bannedRequires = ['slim/', 'laravel/', 'illuminate/', 'symfony/', 'php-di/'];

        foreach (array_keys($require) as $package) {
            foreach ($bannedRequires as $banned) {
                $this->assertStringNotContainsString(
                    $banned,
                    (string) $package,
                    "composer.json requires banned framework package: $package",
                );
            }
        }
    }

    public function testProviderApiBoundaries(): void
    {
        $bannedMethods = [
            'log', 'record', 'read', 'find', 'paginate', 'dispatch', 'route', 'logger', 'recorder', 'reader', 'repository', 'get', 'make', 'resolve',
        ];
        $expectedMethods = [
            'authoritativeAudit',
            'auditTrail',
            'securitySignals',
            'behaviorTrace',
            'diagnosticsTelemetry',
            'deliveryOperations',
        ];

        foreach ([EventLoggingProvider::class, EventReadingProvider::class] as $provider) {
            $providerRef = new ReflectionClass($provider);
            foreach ($providerRef->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                if ($method->isConstructor()) {
                    continue;
                }

                $methodName = $method->getName();
                $this->assertNotContains(
                    strtolower($methodName),
                    $bannedMethods,
                    "$provider introduces banned generic method: $methodName",
                );
            }

            foreach ($expectedMethods as $expectedMethod) {
                $this->assertTrue(
                    $providerRef->hasMethod($expectedMethod),
                    "$provider must retain explicit typed accessor: $expectedMethod()",
                );
            }
        }

        $this->assertTrue(class_exists(EventLoggingProviderFactory::class));
        $factoryRef = new ReflectionClass(EventLoggingProviderFactory::class);
        foreach ($factoryRef->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->isConstructor()) {
                continue;
            }
            $methodName = $method->getName();
            $this->assertNotContains(
                strtolower($methodName),
                $bannedMethods,
                "EventLoggingProviderFactory introduces banned generic method: $methodName",
            );
        }

        $authAuditFactoryRef = new ReflectionClass(AuthoritativeAuditFactory::class);
        $createMethod = $authAuditFactoryRef->getMethod('create');
        foreach ($createMethod->getParameters() as $param) {
            $type = $param->getType();
            if ($type instanceof \ReflectionNamedType) {
                $typeName = $type->getName();
                $this->assertStringNotContainsString(
                    'LoggerInterface',
                    $typeName,
                    "AuthoritativeAuditFactory::create must not accept a PSR Logger",
                );
            }
        }
    }

    #[DataProvider('writers')]
    public function testEveryDomainHasOneWriterContract(string $interface, string $implementation, string $recorder): void
    {
        $this->assertTrue(interface_exists($interface));
        $this->assertSame(['write'], get_class_methods($interface));
        $this->assertTrue(is_subclass_of($implementation, $interface));
        $this->assertSame(['__construct', 'write'], get_class_methods($implementation));

        $parameter = (new ReflectionMethod($recorder, '__construct'))->getParameters()[0];
        $this->assertSame(['writer', $interface], [$parameter->getName(), (string) $parameter->getType()]);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function writers(): iterable
    {
        $domains = [
            'AuthoritativeAudit' => 'AuthoritativeAuditOutboxWriter',
            'AuditTrail' => 'AuditTrailWriter',
            'SecuritySignals' => 'SecuritySignalsWriter',
            'BehaviorTrace' => 'BehaviorTraceWriter',
            'DiagnosticsTelemetry' => 'DiagnosticsTelemetryWriter',
            'DeliveryOperations' => 'DeliveryOperationsWriter',
        ];
        foreach ($domains as $domain => $writer) {
            $namespace = 'Maatify\\EventLogging\\' . $domain;
            yield $domain => [
                $namespace . '\\Repository\\' . $writer . 'Interface',
                $namespace . '\\Repository\\Mysql\\' . $writer . 'MysqlRepository',
                $namespace . '\\Service\\' . $domain . 'Recorder',
            ];
        }
    }

    #[DataProvider('renamedWriters')]
    public function testTheFormerWriterNamesDoNotExist(string $domain): void
    {
        $repository = 'Maatify\\EventLogging\\' . $domain . '\\Repository\\';
        // Loading the current types first also runs an alias that is declared next to them.
        $this->assertTrue(interface_exists($repository . $domain . 'WriterInterface'));
        $this->assertTrue(class_exists($repository . 'Mysql\\' . $domain . 'WriterMysqlRepository'));

        foreach ([$domain . 'LoggerInterface', 'Mysql\\' . $domain . 'LoggerMysqlRepository'] as $former) {
            $this->assertFalse(interface_exists($repository . $former) || class_exists($repository . $former), $former);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function renamedWriters(): iterable
    {
        foreach (['AuditTrail', 'SecuritySignals', 'DiagnosticsTelemetry', 'DeliveryOperations'] as $domain) {
            yield $domain => [$domain];
        }
    }

    public function testOnlyDefaultPoliciesAndRecordersCanBeExtended(): void
    {
        $expected = [];
        foreach (['AuditTrail', 'AuthoritativeAudit', 'BehaviorTrace', 'DeliveryOperations', 'DiagnosticsTelemetry', 'SecuritySignals'] as $domain) {
            $service = 'Maatify\\EventLogging\\' . $domain . '\\Service\\' . $domain;
            array_push($expected, $service . 'DefaultPolicy', $service . 'Recorder');
        }

        $open = [];
        $source = (string) realpath(__DIR__ . '/../../src');
        foreach ($this->getSrcFiles() as $file) {
            $path = substr((string) realpath($file), strlen($source) + 1, -strlen('.php'));
            $type = 'Maatify\\EventLogging\\' . str_replace('/', '\\', $path);
            if (class_exists($type) && ! (new ReflectionClass($type))->isFinal()) {
                $open[] = $type;
            } else {
                $this->assertTrue(class_exists($type) || interface_exists($type), $type);
            }
        }
        sort($open);

        $this->assertSame($expected, $open);
    }

    public function testSourceDeclaresNoClassAlias(): void
    {
        foreach ($this->getSrcFiles() as $file) {
            $this->assertStringNotContainsStringIgnoringCase('class_alias', (string) file_get_contents($file), $file);
        }
    }

    public function testEveryDomainOffersSequentialRead(): void
    {
        foreach (['AuditTrail', 'AuthoritativeAudit', 'BehaviorTrace', 'DeliveryOperations', 'DiagnosticsTelemetry', 'SecuritySignals'] as $domain) {
            $interface = "Maatify\\EventLogging\\$domain\\Repository\\{$domain}QueryInterface";
            $this->assertTrue(interface_exists($interface));
            $read = new \ReflectionMethod($interface, 'read');
            [$cursor, $limit] = $read->getParameters();

            $this->assertSame("?Maatify\\EventLogging\\$domain\\Criteria\\{$domain}CursorDTO", (string) $cursor->getType());
            $this->assertFalse($cursor->isDefaultValueAvailable());
            $this->assertSame(100, $limit->getDefaultValue());
            $this->assertSame('iterable', (string) $read->getReturnType());
        }
    }

    public function testRecordAndTheCommandsFollowOneArgumentOrder(): void
    {
        $order = [
            'action', 'eventKey', 'signalType', 'channel', 'operationType', 'status', 'attemptNo', 'severity', 'riskLevel',
            'actorType', 'actorId',
            'entityType', 'entityId', 'targetType', 'targetId', 'subjectType', 'subjectId',
            'metadata', 'payload',
            'correlationId', 'requestId', 'routeName', 'ipAddress', 'userAgent',
            'referrerRouteName', 'referrerPath', 'referrerHost', 'durationMs',
            'scheduledAt', 'completedAt', 'provider', 'providerMessageId', 'errorCode', 'errorMessage',
        ];

        foreach (RecordedEvents::all() as $domain => $event) {
            $arguments = [];
            foreach ([[$event['recorder'], 'record'], [$event['command'], '__construct']] as [$class, $method]) {
                $arguments[] = array_map(
                    static fn(\ReflectionParameter $parameter): string => $parameter->getName() . ($parameter->isOptional() ? ' = ' . var_export($parameter->getDefaultValue(), true) : ''),
                    (new ReflectionMethod($class, $method))->getParameters(),
                );
            }

            $this->assertSame($arguments[0], $arguments[1], $domain);
            $names = array_map(static fn(string $argument): string => explode(' ', $argument)[0], $arguments[0]);
            $this->assertSame(array_values(array_intersect($order, $names)), $names, $domain);
        }
    }

    public function testClockContractUsesSharedCommonAsSourceOfTruth(): void
    {
        $this->assertFileDoesNotExist(__DIR__ . '/../../src/Common/SystemClock.php');
        $this->assertFileDoesNotExist(__DIR__ . '/../../src/Common/ClockInterface.php');

        $clockAwareProductionFiles = [];
        foreach ($this->getSrcFiles() as $file) {
            $content = (string) file_get_contents((string) $file);

            $this->assertStringNotContainsString(
                'Maatify\\EventLogging\\Common\\SystemClock',
                $content,
                "File $file must not use the removed local SystemClock",
            );
            $this->assertStringNotContainsString(
                'Maatify\\EventLogging\\Common\\ClockInterface',
                $content,
                "File $file must not use the removed internal ClockInterface",
            );

            if (str_contains($content, 'ClockInterface')) {
                $clockAwareProductionFiles[] = $file;
                $this->assertStringContainsString(
                    ClockInterface::class,
                    $content,
                    "File $file must use SharedCommon ClockInterface",
                );
            }

            $this->assertStringNotContainsString(
                'new SystemClock(',
                $content,
                "File $file must not define a package-local concrete clock",
            );
        }

        $this->assertNotEmpty($clockAwareProductionFiles, 'Production must consume SharedCommon ClockInterface.');

        $factoryRef = new ReflectionClass(EventLoggingProviderFactory::class);
        $clockParameter = $factoryRef->getMethod('createDefault')->getParameters()[1] ?? null;
        $this->assertNotNull($clockParameter);
        $type = $clockParameter->getType();
        $this->assertInstanceOf(\ReflectionNamedType::class, $type);
        $this->assertSame(ClockInterface::class, $type->getName());
    }

    public function testStorageExceptionsUseSystemMaatifyException(): void
    {
        $exceptionClasses = [
            \Maatify\EventLogging\AuthoritativeAudit\Exception\AuthoritativeAuditStorageException::class,
            \Maatify\EventLogging\AuditTrail\Exception\AuditTrailStorageException::class,
            \Maatify\EventLogging\SecuritySignals\Exception\SecuritySignalsStorageException::class,
            \Maatify\EventLogging\BehaviorTrace\Exception\BehaviorTraceStorageException::class,
            \Maatify\EventLogging\DiagnosticsTelemetry\Exception\DiagnosticsTelemetryStorageException::class,
            \Maatify\EventLogging\DeliveryOperations\Exception\DeliveryOperationsStorageException::class,
        ];

        foreach ($exceptionClasses as $exceptionClass) {
            $ref = new ReflectionClass($exceptionClass);
            $content = (string) file_get_contents((string) $ref->getFileName());

            $this->assertTrue($ref->isSubclassOf(SystemMaatifyException::class));
            $this->assertStringContainsString('extends SystemMaatifyException', $content);
            $this->assertStringNotContainsString('extends RuntimeException', $content);
            $this->assertStringNotContainsString('DatabaseConnectionMaatifyException', $content);
            $this->assertTrue($ref->hasMethod('defaultErrorCode'));
        }
    }

    public function testDomainIsolation(): void
    {
        $expectedDomains = [
            'AuthoritativeAudit',
            'AuditTrail',
            'SecuritySignals',
            'BehaviorTrace',
            'DiagnosticsTelemetry',
            'DeliveryOperations',
        ];

        foreach ($expectedDomains as $domain) {
            $this->assertDirectoryExists(__DIR__ . '/../../src/' . $domain);
        }

        $source = (string) realpath(__DIR__ . '/../../src');
        $shared = [];
        foreach ($this->getSrcFiles() as $file) {
            $path = substr((string) realpath($file), strlen($source) + 1, -strlen('.php'));
            $directory = explode('/', $path)[0];
            if (! in_array($directory, $expectedDomains, true)) {
                $shared[] = $path;
            }
            if (in_array($directory, [...$expectedDomains, 'Common', 'Exception'], true)) {
                foreach (array_diff($expectedDomains, [$directory]) as $other) {
                    $this->assertDoesNotMatchRegularExpression('/\b' . $other . '\\\\/', (string) file_get_contents($file), "$path uses the domain $other");
                }
            }
        }
        sort($shared);

        // A new shared type belongs here only when several domains need it and it is no generic logger or record.
        $this->assertSame([
            'Adapter/EventLoggingBindings',
            'Common/DTO/ActorCountDTO',
            'Common/DTO/RetentionRunResultDTO',
            'Common/DTO/TrendPointDTO',
            'Common/DTO/ValueCountDTO',
            'Common/DateTimeFormat',
            'Common/Enum/TrendIntervalEnum',
            'Common/FailOpenReporter',
            'Common/FailureDescription',
            'Common/HostId',
            'Common/MetadataEncoder',
            'Common/MetadataSanitizer',
            'Common/Repository/Mysql/EventArchive',
            'Common/Repository/Mysql/EventTables',
            'Common/Repository/Mysql/OwnTransaction',
            'Common/Repository/Mysql/RowReader',
            'Common/Repository/Mysql/StatementExecutor',
            'Common/RequestContext',
            'Common/SecretKeyName',
            'Common/TextLimiter',
            'Common/TrendPeriods',
            'Common/UrlSanitizer',
            'Exception/EventLoggingExceptionInterface',
            'Exception/RowHydrationException',
            'Facade/EventLoggingProvider',
            'Facade/EventReadingProvider',
            'Factory/EventLoggingProviderFactory',
        ], $shared);

        $tables = [];
        foreach ($this->getSqlFiles() as $file) {
            preg_match_all('/\bCREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?(\w+)/i', (string) file_get_contents($file), $created);
            array_push($tables, ...$created[1]);
        }
        sort($tables);
        $this->assertSame([
            'maa_event_logging_audit_trail',
            'maa_event_logging_audit_trail_archive',
            'maa_event_logging_authoritative_audit_log',
            'maa_event_logging_authoritative_audit_outbox',
            'maa_event_logging_authoritative_audit_pending',
            'maa_event_logging_behavior_trace',
            'maa_event_logging_behavior_trace_archive',
            'maa_event_logging_delivery_operations',
            'maa_event_logging_diagnostics_telemetry',
            'maa_event_logging_security_signals',
        ], $tables);
    }

    private function stripComments(string $source): string
    {
        $tokens = token_get_all($source);
        $code = '';
        foreach ($tokens as $token) {
            if (is_string($token)) {
                $code .= $token;
            } else {
                list($id, $text) = $token;
                if ($id !== T_COMMENT && $id !== T_DOC_COMMENT) {
                    $code .= $text;
                }
            }
        }
        return $code;
    }
}
