<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Requirements;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Tools\Requirements\InstalledPackages;

final class InstalledPackagesTest extends TestCase
{
    private const INSTALLED = __DIR__ . '/data/vendor/composer/installed.json';

    #[Test]
    public function givesTheVersionOfAPackageWithoutThePrefixOfItsTag(): void
    {
        $packages = new InstalledPackages(self::INSTALLED);

        self::assertSame('1.2.3', $packages->version('acme/library'));
        self::assertSame('4.5.6', $packages->version('acme/tool'));
    }

    #[Test]
    public function refusesAPackageThatIsNotInstalled(): void
    {
        $packages = new InstalledPackages(self::INSTALLED);

        $this->expectException(\RuntimeException::class);

        $packages->version('acme/absent');
    }

    /**
     * Composer writes no path for a package without files, a metapackage
     */
    #[Test]
    public function givesTheDirectoriesOfThePackagesThatASiteHolds(): void
    {
        $packages = new InstalledPackages(self::INSTALLED);

        self::assertSame(
            [__DIR__ . '/data/vendor/composer/../acme/library/'],
            $packages->runtimeDirectories(),
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function filesThatComposerDidNotWrite(): iterable
    {
        yield 'no JSON' => ['package.php'];
        yield 'no packages' => ['installed-without-packages.json'];
        yield 'no names of the packages of development' => [
            'installed-without-development-names.json',
        ];
        yield 'no file' => ['absent.json'];
    }

    #[Test]
    #[DataProvider('filesThatComposerDidNotWrite')]
    public function refusesAFileThatComposerDidNotWrite(string $file): void
    {
        $this->expectException(\RuntimeException::class);

        new InstalledPackages(__DIR__ . '/data/' . $file);
    }
}
