<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Tools\SourceDirectory;

final class SourceDirectoryTest extends TestCase
{
    /**
     * @return iterable<string, array{string, ?string, bool}>
     */
    public static function files(): iterable
    {
        $path = '/package/source';

        yield 'a file of the directory' => [$path, $path . '/Zminna.php', true];
        yield 'a file of a directory inside it' => [
            $path,
            $path . '/Tag/Domain/Tag.php',
            true,
        ];
        yield 'a file of the directory given with a slash at its end' => [
            $path . '/',
            $path . '/Zminna.php',
            true,
        ];
        yield 'a file of a directory whose name starts as its own' => [
            $path,
            $path . '2/Zminna.php',
            false,
        ];
        yield 'a file beside the directory' => [
            $path,
            '/package/tools/Zminna.php',
            false,
        ];
        yield 'no file' => [$path, null, false];
    }

    #[Test]
    #[DataProvider('files')]
    public function holdsTheFilesInsideTheDirectory(
        string $path,
        ?string $file,
        bool $isHeld,
    ): void {
        self::assertSame($isHeld, (new SourceDirectory($path))->holds($file));
    }
}
