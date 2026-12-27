<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests;

use PHPUnit\Framework\Assert;

/**
 * a copy of the package, built from the checkout
 * as `environment/package.sh` builds it from the index:
 * `ENTRIES`, and the packages that it ships with the autoloader of Composer,
 * as `environment/install-dependencies.sh` adds them
 */
final class Package
{
    /**
     * the entries of the root that `git archive` exports
     */
    public const ENTRIES = [
        'LICENSE',
        'composer.json',
        'functions.php',
        'readme.txt',
        'source',
        'zminna.php',
    ];

    /**
     * builds the package in the directory, which must not exist
     */
    public static function build(string $directory): void
    {
        $root = dirname(__DIR__);

        foreach (self::ENTRIES as $entry) {
            FileTree::copy($root . '/' . $entry, $directory . '/' . $entry);
        }

        $process = Process::run([
            'sh',
            $root . '/environment/install-dependencies.sh',
            $directory,
        ]);
        Assert::assertSame(0, $process->exitCode, $process->errorOutput);
    }
}
