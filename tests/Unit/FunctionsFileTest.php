<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Tests\Process;

/**
 * loads the file of functions in a PHP process of its own
 */
final class FunctionsFileTest extends TestCase
{
    /**
     * a web server that runs any file of a plugin by its address
     * gives a visitor an empty page
     */
    #[Test]
    public function doesNothingOutsideWordPress(): void
    {
        $process = Process::run([
            PHP_BINARY,
            '-r',
            'require $argv[1]; echo "the file went on.";',
            dirname(__DIR__, 2) . '/functions.php',
        ]);

        self::assertSame(
            [0, '', ''],
            [$process->exitCode, $process->output, $process->errorOutput],
        );
    }
}
