<?php

/**
 * the bootstrap of the suite `contract`,
 * which PHPUnit loads after the autoloader of Composer:
 * it unpacks the translation plugins into a directory of the run,
 * which it names to the tests in `ZMINNA_TESTS_PLUGINS`
 * and removes at the end.
 * the archives stay in the directory of `ZMINNA_TESTS_ARCHIVES`
 */

declare(strict_types=1);

use Polunich\Zminna\Tests\FileTree;
use Polunich\Zminna\Tests\Process;

$directory = sys_get_temp_dir() . '/translation-plugins-' . getmypid();
mkdir($directory);
register_shutdown_function(FileTree::remove(...), $directory);

$unpacking = Process::run([
    'sh',
    __DIR__ . '/unpack-plugins.sh',
    (string) getenv('ZMINNA_TESTS_ARCHIVES'),
    $directory,
]);

if ($unpacking->exitCode !== 0) {
    throw new RuntimeException(
        "the translation plugins were not unpacked: {$unpacking->errorOutput}",
    );
}

putenv("ZMINNA_TESTS_PLUGINS={$directory}");
