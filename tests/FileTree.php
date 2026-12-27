<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests;

use PHPUnit\Framework\Assert;

/**
 * copies and removes files, and directories with all that they hold
 */
final class FileTree
{
    public static function copy(string $from, string $to): void
    {
        if (is_file($from)) {
            if (!is_dir(dirname($to))) {
                mkdir(dirname($to), 0o777, true);
            }

            copy($from, $to);

            return;
        }

        mkdir($to, 0o777, true);

        foreach (self::entries($from) as $entry) {
            self::copy("{$from}/{$entry}", "{$to}/{$entry}");
        }
    }

    public static function remove(string $path): void
    {
        if (is_dir($path) && !is_link($path)) {
            foreach (self::entries($path) as $entry) {
                self::remove("{$path}/{$entry}");
            }

            rmdir($path);
        } elseif (file_exists($path) || is_link($path)) {
            unlink($path);
        }
    }

    /**
     * @return list<string>
     */
    private static function entries(string $directory): array
    {
        $entries = scandir($directory);
        Assert::assertIsArray($entries);

        return array_values(array_diff($entries, ['.', '..']));
    }
}
