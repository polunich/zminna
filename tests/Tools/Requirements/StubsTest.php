<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Requirements;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Tools\Requirements\Stubs;

final class StubsTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string|null}>
     */
    public static function names(): iterable
    {
        yield 'a class' => ['class', 'DOMDocument', 'dom'];
        yield 'a class in another case' => ['class', 'domdocument', 'dom'];
        yield 'a class that the stubs do not declare' => [
            'class',
            'Acme',
            null,
        ];
        yield 'a function' => ['function', 'array_map', 'standard'];
        yield 'a function in another case' => [
            'function',
            'Array_Map',
            'standard',
        ];
        yield 'a function that the stubs do not declare' => [
            'function',
            'acme_function',
            null,
        ];
        yield 'a constant' => ['constant', 'PHP_EOL', 'Core'];
        yield 'a constant in another case' => ['constant', 'php_eol', null];
        yield 'a constant in a namespace' => [
            'constant',
            'Dom\HTML_NO_DEFAULT_NS',
            'dom',
        ];
    }

    #[Test]
    #[DataProvider('names')]
    public function givesTheExtensionThatDeclaresAName(
        string $kind,
        string $name,
        ?string $extension,
    ): void {
        $stubs = new Stubs();

        self::assertSame($extension, match ($kind) {
            'class' => $stubs->classExtension($name),
            'function' => $stubs->functionExtension($name),
            default => $stubs->constantExtension($name),
        });
    }

    /**
     * the package `jetbrains/phpstorm-stubs` holds the commit of the stubs
     * that the PHAR of PHPStan carries,
     * so that a name has one extension for PHPStan
     * and for the rules of `tools/`.
     * the test reads the files that Composer writes:
     * the answers of `Composer\InstalledVersions` change
     * once a test of a rule has loaded the PHAR
     */
    #[Test]
    public function readsTheStubsThatPhpstanReads(): void
    {
        $vendor = dirname(__DIR__, 3) . '/vendor';

        self::assertSame(
            self::stubsReference($vendor . '/composer/installed.php'),
            self::stubsReference(
                'phar://' . $vendor
                . '/phpstan/phpstan/phpstan.phar/vendor/composer/installed.php',
            ),
        );
    }

    /**
     * the commit of `jetbrains/phpstorm-stubs`
     * in a list of the packages that Composer installed
     */
    private static function stubsReference(string $installedFile): string
    {
        $installed = require $installedFile;
        self::assertIsArray($installed);
        $versions = $installed['versions'] ?? null;
        self::assertIsArray($versions);
        $stubs = $versions['jetbrains/phpstorm-stubs'] ?? null;
        self::assertIsArray($stubs);
        $reference = $stubs['reference'] ?? null;
        self::assertIsString($reference);

        return $reference;
    }
}
