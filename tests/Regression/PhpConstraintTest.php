<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Tests\Regression;

use Composer\Semver\Semver;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/** Checks the declared PHP range with Composer's own constraint rules, without running those versions. */
#[CoversNothing]
final class PhpConstraintTest extends TestCase
{
    #[TestWith(['8.3.99', false])]
    #[TestWith(['8.4.0', true])]
    #[TestWith(['8.5.0', true])]
    #[TestWith(['8.6.0', true])]
    #[TestWith(['8.99.0', true])]
    #[TestWith(['9.0.0', false])]
    public function testComposerAcceptsOnlyTheDeclaredPhpRange(string $version, bool $accepted): void
    {
        $manifest = json_decode((string) file_get_contents(__DIR__ . '/../../composer.json'), true);
        $this->assertIsArray($manifest);
        $require = $manifest['require'] ?? null;
        $this->assertIsArray($require);
        $constraint = $require['php'] ?? null;
        $this->assertIsString($constraint);

        $this->assertSame($accepted, Semver::satisfies($version, $constraint));
    }
}
