<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Requirements;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Tools\Requirements\InstalledPackages;
use Polunich\Zminna\Tools\Requirements\RuntimePackages;

final class RuntimePackagesTest extends TestCase
{
    #[Test]
    public function holdsTheFilesOfAPackageThatASiteHolds(): void
    {
        $packages = self::packages();

        self::assertTrue(
            $packages->holds(__DIR__ . '/data/vendor/acme/library/Client.php'),
        );
    }

    /**
     * the autoloader of Composer names a file of a package
     * through the directory of Composer
     */
    #[Test]
    public function holdsAFileThatThePathOfComposerNames(): void
    {
        $packages = self::packages();

        self::assertTrue($packages->holds(
            __DIR__ . '/data/vendor/composer/../acme/library/Client.php',
        ));
    }

    #[Test]
    public function holdsNoFileOfAPackageForDevelopment(): void
    {
        $packages = self::packages();

        self::assertFalse(
            $packages->holds(__DIR__ . '/data/vendor/acme/tool/Helper.php'),
        );
    }

    /**
     * a directory whose name starts as the name of a package
     * does not lie inside it
     */
    #[Test]
    public function holdsNoFileBesideAPackage(): void
    {
        $packages = self::packages();

        self::assertFalse($packages->holds(
            __DIR__ . '/data/vendor/acme/library-2/Client.php',
        ));
        self::assertFalse($packages->holds(null));
    }

    private static function packages(): RuntimePackages
    {
        return new RuntimePackages(new InstalledPackages(
            __DIR__ . '/data/vendor/composer/installed.json',
        ));
    }
}
