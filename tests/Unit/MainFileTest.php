<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Tests\FileTree;
use Polunich\Zminna\Tests\Package;
use Polunich\Zminna\Tests\Process;

/**
 * loads the main file of two copies of the package
 * in a PHP process of its own,
 * without the autoloader of the tests and without WordPress:
 * the script declares the functions of WordPress that loading them calls,
 * and counts the hooks that they add.
 * the process declares the tag processor of WordPress,
 * which a class of the package extends,
 * as WordPress declares it before it loads a plugin (`wp-settings.php`)
 */
final class MainFileTest extends TestCase
{
    /**
     * what the process runs: the main file of the first copy,
     * then the checks of its autoloader,
     * then the main file of the second copy.
     * the functions of WordPress that the main file calls
     * answer as they do before `init`, when WordPress loads a plugin
     */
    private const SCRIPT = <<<'PHP'
        <?php

        declare(strict_types=1);

        [, $first, $second, $isInWordPress, $tagProcessor] = $argv;
        $GLOBALS['hookCount'] = 0;
        function add_action(mixed ...$arguments): bool
        {
            $GLOBALS['hookCount']++;

            return true;
        }
        function add_filter(mixed ...$arguments): bool
        {
            $GLOBALS['hookCount']++;

            return true;
        }
        function did_action(string $hookName): int
        {
            return 0;
        }
        function doing_action(?string $hookName = null): bool
        {
            return false;
        }
        $report = static function (array $result): void {
            echo json_encode($result + [
                'hooks' => $GLOBALS['hookCount'],
                'loaders' => count(spl_autoload_functions()),
            ]);
        };
        if ($isInWordPress !== '1') {
            register_shutdown_function(static fn() => $report([
                'isCompositionRootDeclared' => class_exists(
                    'Polunich\Zminna\CompositionRoot',
                    false,
                ),
            ]));
            require $first . '/zminna.php';
            echo 'the main file went on.';

            return;
        }

        define('ABSPATH', '/');
        require $tagProcessor;
        $errors = [];
        set_error_handler(
            static function (int $level, string $message) use (&$errors): bool {
                $errors[] = $message;

                return true;
            },
        );
        require $first . '/zminna.php';

        $prefix = 'Polunich\Zminna\\';
        $directory = $first . '/source/';
        $names = [];
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(
                $directory,
                FilesystemIterator::SKIP_DOTS,
            ),
        );
        foreach ($files as $file) {
            $relative = substr($file->getPathname(), strlen($directory), -4);
            $names[$file->getPathname()] = str_replace('/', '\\', $relative);
        }
        $isDeclared = static fn(string $name): bool
            => class_exists($name)
                || interface_exists($name)
                || trait_exists($name)
                || enum_exists($name);

        $wrongFiles = [];
        foreach ($names as $path => $name) {
            if (
                !$isDeclared($prefix . $name)
                || (new ReflectionClass($prefix . $name))->getFileName()
                    !== realpath($path)
            ) {
                $wrongFiles[] = $name;
            }
        }
        $classMap = require $first
            . '/vendor/composer/autoload_classmap.php';
        $unloadable = array_values(array_filter(
            array_keys($classMap),
            static fn(string $name): bool => !$isDeclared($name),
        ));
        $unprefixed = array_values(array_filter(
            array_keys($classMap),
            static fn(string $name): bool
                => !str_starts_with($name, $prefix)
                    && !str_starts_with($name, 'Composer\\'),
        ));
        $hooksOfFirstCopy = $GLOBALS['hookCount'];

        require $second . '/zminna.php';
        $report([
            'classCount' => count($names),
            'wrongFiles' => $wrongFiles,
            'unloadable' => $unloadable,
            'unprefixed' => $unprefixed,
            'isLibraryPrefixed' => array_key_exists(
                $prefix . 'Vendor\\Polunich\\WpJsonApi\\JsonApi',
                $classMap,
            ),
            'errors' => $errors,
            'classLoaderFile' => (new ReflectionClass(
                'Composer\Autoload\ClassLoader',
            ))->getFileName(),
            'isClassMapAuthoritative' => array_map(
                static fn($loader): bool => $loader->isClassMapAuthoritative(),
                array_values(
                    Composer\Autoload\ClassLoader::getRegisteredLoaders(),
                ),
            ),
            'hooksOfFirstCopy' => $hooksOfFirstCopy,
            'isServiceReturned' => function_exists('zminna')
                && zminna() instanceof Polunich\Zminna\Zminna,
        ]);
        PHP;

    /**
     * the directory of the two copies,
     * built once for the tests of the class: a build runs Composer
     */
    private static string $directory = '';

    public static function setUpBeforeClass(): void
    {
        self::$directory = sys_get_temp_dir() . '/zminna-main-file-'
            . bin2hex(random_bytes(8));
        Package::build(self::$directory . '/first');
        FileTree::copy(
            self::$directory . '/first',
            self::$directory . '/second',
        );
        file_put_contents(self::$directory . '/script.php', self::SCRIPT);
    }

    public static function tearDownAfterClass(): void
    {
        FileTree::remove(self::$directory);
    }

    #[Test]
    public function loadsEveryClassFromItsOwnFileWithItsOwnAutoloader(): void
    {
        $result = $this->resultOfScript(isInWordPress: true);

        self::assertGreaterThan(0, $result['classCount']);
        self::assertSame([], $result['wrongFiles']);
        self::assertSame(
            realpath(
                self::$directory . '/first/vendor/composer/ClassLoader.php',
            ),
            $result['classLoaderFile'],
        );
    }

    #[Test]
    public function loadsEveryNameOfItsClassMapWithoutAnError(): void
    {
        $result = $this->resultOfScript(isInWordPress: true);

        self::assertSame([], $result['unloadable']);
        self::assertSame([], $result['errors']);
    }

    /**
     * a plugin that ships another version of a package loads its own,
     * since every class of the package lies under its namespace
     */
    #[Test]
    public function shipsItsPackagesUnderItsOwnNamespace(): void
    {
        $result = $this->resultOfScript(isInWordPress: true);

        self::assertSame([], $result['unprefixed']);
        self::assertTrue($result['isLibraryPrefixed']);
    }

    /**
     * an authoritative class map answers a name outside it
     * without a look at the file system
     */
    #[Test]
    public function looksForNoClassOutsideItsClassMap(): void
    {
        $result = $this->resultOfScript(isInWordPress: true);

        self::assertSame([true], $result['isClassMapAuthoritative']);
    }

    /**
     * a second copy that declared the function again
     * would end the process with a fatal error
     */
    #[Test]
    public function addsNothingForASecondCopy(): void
    {
        $result = $this->resultOfScript(isInWordPress: true);

        self::assertGreaterThan(0, $result['hooksOfFirstCopy']);
        self::assertSame($result['hooksOfFirstCopy'], $result['hooks']);
        self::assertSame(1, $result['loaders']);
    }

    #[Test]
    public function declaresTheFunctionThatReturnsTheService(): void
    {
        $result = $this->resultOfScript(isInWordPress: true);

        self::assertTrue($result['isServiceReturned']);
    }

    #[Test]
    public function doesNothingOutsideWordPress(): void
    {
        $result = $this->resultOfScript(isInWordPress: false);

        self::assertSame(
            [
                'isCompositionRootDeclared' => false,
                'hooks' => 0,
                'loaders' => 0,
            ],
            $result,
        );
    }

    /**
     * runs the script and gives what it reports
     *
     * @return array<string, mixed>
     */
    private function resultOfScript(bool $isInWordPress): array
    {
        $process = Process::run([
            PHP_BINARY,
            self::$directory . '/script.php',
            self::$directory . '/first',
            self::$directory . '/second',
            $isInWordPress ? '1' : '0',
            dirname(__DIR__, 2) . '/vendor/roots/wordpress-no-content'
                . '/wp-includes/html-api/class-wp-html-tag-processor.php',
        ]);

        self::assertSame('', $process->errorOutput);
        self::assertSame(0, $process->exitCode, $process->output);
        $result = json_decode($process->output, true);
        self::assertIsArray($result, $process->output);

        /** @var array<string, mixed> $result */
        return $result;
    }
}
