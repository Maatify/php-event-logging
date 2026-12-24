<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Support;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionClassConstant;
use ReflectionEnum;
use ReflectionEnumBackedCase;
use ReflectionMethod;
use ReflectionParameter;
use ReflectionProperty;
use RuntimeException;
use SplFileInfo;
use UnitEnum;

/** Describes every public type of the package as text: its kind, constants, properties and method signatures. */
final class PublicContract
{
    private const string ROOT = 'Maatify\\EventLogging\\';

    /** @return list<class-string> Every type in src/ that is not marked `@internal`, sorted by name. */
    public static function types(): array
    {
        $source = (string) realpath(__DIR__ . '/../../src');
        $types = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if (! $file instanceof SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }
            $path = substr($file->getPathname(), strlen($source) + 1, -strlen('.php'));
            $type = self::ROOT . str_replace(DIRECTORY_SEPARATOR, '\\', $path);
            if (! class_exists($type) && ! interface_exists($type)) {
                throw new RuntimeException("Cannot load $type.");
            }
            if (! str_contains((string) (new ReflectionClass($type))->getDocComment(), '@internal')) {
                $types[] = $type;
            }
        }
        sort($types);

        return $types;
    }

    public static function describe(): string
    {
        return implode("\n", array_map(self::type(...), self::types()));
    }

    /** @param class-string $name */
    private static function type(string $name): string
    {
        $type = new ReflectionClass($name);
        $lines = [self::header($type)];

        if (is_subclass_of($name, UnitEnum::class)) {
            foreach ((new ReflectionEnum($name))->getCases() as $case) {
                $lines[] = 'case ' . $case->getName()
                    . ($case instanceof ReflectionEnumBackedCase ? ' = ' . self::value($case->getBackingValue()) : '');
            }
        }
        foreach ($type->getReflectionConstants(ReflectionClassConstant::IS_PUBLIC) as $constant) {
            if (! $constant->isEnumCase() && $constant->getDeclaringClass()->getName() === $name) {
                $lines[] = 'const ' . $constant->getName() . ' = ' . self::value($constant->getValue());
            }
        }
        foreach ($type->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            if (! $property->isPromoted() && ! $type->isEnum() && $property->getDeclaringClass()->getName() === $name) {
                $lines[] = 'public ' . $property->getType() . ' $' . $property->getName();
            }
        }
        foreach ($type->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->isUserDefined() && $method->getDeclaringClass()->getName() === $name) {
                $lines[] = self::method($method);
            }
        }

        // PHP 8.4 reports the type `self` by that word and PHP 8.5 by the name of the class.
        $text = (string) preg_replace('/\bself\b/', addcslashes($name, '\\'), implode("\n    ", $lines));

        return str_replace(self::ROOT, '', $text) . "\n";
    }

    /** @param ReflectionClass<object> $type */
    private static function header(ReflectionClass $type): string
    {
        $parent = $type->getParentClass();
        $interfaces = array_diff($type->getInterfaceNames(), $parent === false ? [] : $parent->getInterfaceNames());
        sort($interfaces);
        $kind = match (true) {
            $type->isInterface() => 'interface',
            $type->isEnum() => 'enum',
            default => ($type->isFinal() ? 'final ' : '') . ($type->isReadOnly() ? 'readonly ' : '') . 'class',
        };

        return $kind . ' ' . $type->getName()
            . ($parent === false ? '' : ' extends ' . $parent->getName())
            . ($interfaces === [] ? '' : ' : ' . implode(', ', $interfaces));
    }

    private static function method(ReflectionMethod $method): string
    {
        $parameters = array_map(static function (ReflectionParameter $parameter) use ($method): string {
            $promoted = $parameter->isPromoted()
                && $method->getDeclaringClass()->getProperty($parameter->getName())->isPublic();

            return ($promoted ? 'public ' : '') . $parameter->getType() . ' '
                . ($parameter->isVariadic() ? '...' : '') . '$' . $parameter->getName()
                . ($parameter->isDefaultValueAvailable() ? ' = ' . self::value($parameter->getDefaultValue()) : '');
        }, $method->getParameters());

        return ($method->isStatic() ? 'static ' : '') . $method->getName() . '(' . implode(', ', $parameters) . ')'
            . ($method->hasReturnType() ? ': ' . $method->getReturnType() : '');
    }

    private static function value(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
