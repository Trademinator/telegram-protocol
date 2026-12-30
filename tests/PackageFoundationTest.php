<?php

declare(strict_types=1);

namespace Trademinator\TelegramProtocol\Tests;

use Composer\Autoload\ClassLoader;
use Composer\Semver\Semver;
use PHPUnit\Framework\TestCase;

final class PackageFoundationTest extends TestCase
{
    public function testRuntimeHasNoThirdPartyDependenciesOrStartupHooks(): void
    {
        $manifest = $this->manifest();

        self::assertSame(['php'], array_keys($manifest['require']));
        self::assertArrayNotHasKey('files', $manifest['autoload']);
        self::assertArrayNotHasKey('bin', $manifest);
        self::assertArrayNotHasKey('extra', $manifest);
    }

    public function testPhp83IsSupportedAndPhp82IsRejected(): void
    {
        $constraint = $this->manifest()['require']['php'];

        self::assertTrue(Semver::satisfies('8.3.0', $constraint));
        self::assertTrue(Semver::satisfies('8.4.0', $constraint));
        self::assertTrue(Semver::satisfies('8.5.0', $constraint));
        self::assertFalse(Semver::satisfies('8.2.99', $constraint));
        self::assertFalse(Semver::satisfies('9.0.0', $constraint));
    }

    public function testComposerRegistersSourceNamespace(): void
    {
        $loader = require dirname(__DIR__) . '/vendor/autoload.php';

        self::assertInstanceOf(ClassLoader::class, $loader);
        $paths = $loader->getPrefixesPsr4()['Trademinator\\TelegramProtocol\\'] ?? [];
        self::assertContains(realpath(dirname(__DIR__) . '/src'), array_map('realpath', $paths));
    }

    public function testDevelopmentNamespaceLoadsThroughComposer(): void
    {
        self::assertTrue(class_exists(Fixtures\AutoloadProbe::class));
    }

    public function testPackageIdentityAndLicenseRemainPublicMit(): void
    {
        $manifest = $this->manifest();

        self::assertSame('trademinator/telegram-protocol', $manifest['name']);
        self::assertSame('library', $manifest['type']);
        self::assertSame('MIT', $manifest['license']);
        self::assertStringContainsString('MIT License', file_get_contents(dirname(__DIR__) . '/LICENSE'));
    }

    /** @return array<string, mixed> */
    private function manifest(): array
    {
        return json_decode(
            file_get_contents(dirname(__DIR__) . '/composer.json'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
    }
}
