<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Requirements;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Tools\Requirements\PackageCode;

final class PackageCodeTest extends TestCase
{
    /**
     * @return iterable<string, array{?string, bool}>
     */
    public static function files(): iterable
    {
        yield 'a file of the directory' => ['/plugin/source/Plugin.php', true];
        yield 'a file below the directory' => [
            '/plugin/source/Tag/Tag.php',
            true,
        ];
        yield 'a file that the package names' => ['/plugin/zminna.php', true];
        yield 'a directory that starts with the same name' => [
            '/plugin/sources/Plugin.php',
            false,
        ];
        yield 'a file that starts with the same name' => [
            '/plugin/zminna.php.orig',
            false,
        ];
        yield 'a file of the tests' => ['/plugin/tests/PluginTest.php', false];
        yield 'no file' => [null, false];
    }

    #[Test]
    #[DataProvider('files')]
    public function holdsTheFilesAndTheDirectoriesOfThePackage(
        ?string $file,
        bool $isHeld,
    ): void {
        $packageCode = new PackageCode(
            ['/plugin/source/'],
            ['/plugin/zminna.php'],
        );

        self::assertSame($isHeld, $packageCode->holds($file));
    }

    #[Test]
    public function readsADirectoryWithoutItsLastSlash(): void
    {
        $packageCode = new PackageCode(['/plugin/source'], []);

        self::assertTrue($packageCode->holds('/plugin/source/Plugin.php'));
        self::assertFalse($packageCode->holds('/plugin/sources/Plugin.php'));
    }
}
