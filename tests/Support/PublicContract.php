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
use ReflectionType;
use RuntimeException;
use SplFileInfo;
use UnitEnum;

/**
 * Describes every public type of the package as text: its modifiers, parents, constants, properties and signatures, as
 * PHP declares them.
 *
 * Protected members are part of the description only where the host can extend the class.
 */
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
        foreach ($type->getReflectionConstants() as $constant) {
            if (! $constant->isEnumCase() && self::isContract($constant, $type)) {
                $lines[] = self::flags(['final' => $constant->isFinal(), 'protected' => $constant->isProtected()])
                    . 'const ' . self::native($constant->getType(), $name) . $constant->getName()
                    . ' = ' . self::value($constant->getValue());
            }
        }
        foreach ($type->getProperties() as $property) {
            if (! $property->isPromoted() && ! $type->isEnum() && self::isContract($property, $type)) {
                $lines[] = self::property($property) . self::native($property->getType(), $name) . '$' . $property->getName();
            }
        }
        foreach ($type->getMethods() as $method) {
            if ($method->isUserDefined() && (self::isContract($method, $type) || self::isOwnConstructor($method, $type))) {
                $lines[] = self::method($method);
            }
        }

        return implode("\n    ", $lines) . "\n";
    }

    /**
     * True for a member that the type itself declares and that a caller or a subclass can use.
     *
     * @param ReflectionClass<object> $type
     */
    private static function isContract(ReflectionClassConstant|ReflectionProperty|ReflectionMethod $member, ReflectionClass $type): bool
    {
        return $member->getDeclaringClass()->getName() === $type->getName()
            && ($member->isPublic() || ($member->isProtected() && ! $type->isFinal()));
    }

    /**
     * A constructor that is not public decides whether the host can create the object, so it is always described.
     *
     * @param ReflectionClass<object> $type
     */
    private static function isOwnConstructor(ReflectionMethod $method, ReflectionClass $type): bool
    {
        return $method->isConstructor() && $method->getDeclaringClass()->getName() === $type->getName();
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
            default => self::flags([
                'abstract' => $type->isAbstract(),
                'final' => $type->isFinal(),
                'readonly' => $type->isReadOnly(),
            ]) . 'class',
        };

        return $kind . ' ' . self::shorten($type->getName())
            . ($parent === false ? '' : ' extends ' . self::shorten($parent->getName()))
            . ($interfaces === [] ? '' : ' : ' . implode(', ', array_map(self::shorten(...), $interfaces)));
    }

    /** Returns the modifiers of a property. A readonly class already says that its properties are readonly. */
    private static function property(ReflectionProperty $property): string
    {
        return self::flags([
            'abstract' => $property->isAbstract(),
            'final' => $property->isFinal(),
            'public' => $property->isPublic(),
            'protected' => $property->isProtected(),
            'private(set)' => $property->isPrivateSet(),
            'protected(set)' => $property->isProtectedSet() && ! $property->isReadOnly(),
            'static' => $property->isStatic(),
            'readonly' => $property->isReadOnly() && ! $property->getDeclaringClass()->isReadOnly(),
        ]);
    }

    private static function method(ReflectionMethod $method): string
    {
        $type = $method->getDeclaringClass();
        $parameters = array_map(static function (ReflectionParameter $parameter) use ($type): string {
            $property = $parameter->isPromoted() ? $type->getProperty($parameter->getName()) : null;

            return ($property !== null && self::isContract($property, $type) ? self::property($property) : '')
                . self::native($parameter->getType(), $type->getName())
                . ($parameter->isPassedByReference() ? '&' : '')
                . ($parameter->isVariadic() ? '...' : '')
                . '$' . $parameter->getName()
                . ($parameter->isDefaultValueAvailable() ? ' = ' . self::value($parameter->getDefaultValue()) : '');
        }, $method->getParameters());

        return self::flags([
            'abstract' => $method->isAbstract() && ! $type->isInterface(),
            'final' => $method->isFinal(),
            'protected' => $method->isProtected(),
            'private' => $method->isPrivate(),
            'static' => $method->isStatic(),
        ])
            . ($method->returnsReference() ? '&' : '') . $method->getName() . '(' . implode(', ', $parameters) . ')'
            . ($method->hasReturnType() ? ': ' . rtrim(self::native($method->getReturnType(), $type->getName())) : '');
    }

    /** @param array<string, bool> $flags */
    private static function flags(array $flags): string
    {
        return implode('', array_map(static fn(string $flag): string => "$flag ", array_keys(array_filter($flags))));
    }

    /** Writes a type followed by a space. PHP 8.4 reports `self` by that word and PHP 8.5 by the name of the class. */
    private static function native(?ReflectionType $type, string $self): string
    {
        return $type === null
            ? ''
            : self::shorten((string) preg_replace('/\bself\b/', addcslashes($self, '\\'), (string) $type)) . ' ';
    }

    private static function shorten(string $name): string
    {
        return str_replace(self::ROOT, '', $name);
    }

    private static function value(mixed $value): string
    {
        if ($value instanceof UnitEnum) {
            return self::shorten($value::class) . '::' . $value->name;
        }

        return json_encode($value, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
