<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Tests\FileTree;
use Polunich\Zminna\Tests\Package;
use Polunich\Zminna\Tests\Process;

/**
 * the package, built from the checkout as `Package` builds it:
 * it holds the entries that `git archive` exports
 * and the packages that it ships,
 * and works in a WordPress that a process of its own loads,
 * without the autoloader of the tests
 */
final class PackageTest extends TestCase
{
    /**
     * what the process runs: the WordPress of the suite,
     * set up as the test library sets it up (`includes/bootstrap.php`),
     * with the package as its one active plugin, a source of its own
     * and an editor as the current user,
     * inside a transaction that it rolls back,
     * so that it leaves nothing in the database
     */
    private const SCRIPT = <<<'PHP'
        <?php

        declare(strict_types=1);

        use Polunich\Zminna\Source\Domain\Lookup\Result;

        [, $configFile, $functionsFile, $pluginDirectory, $reportFile] = $argv;
        define('WP_PLUGIN_DIR', $pluginDirectory);
        define('DISABLE_WP_CRON', true);
        require $configFile;
        require $functionsFile;
        tests_reset__SERVER();
        $PHP_SELF = $GLOBALS['PHP_SELF'] = $_SERVER['PHP_SELF'] = '/index.php';
        define('WP_DEFAULT_THEME', 'default');
        $wp_theme_directories = [
            dirname($functionsFile, 2) . '/data/themedir1',
        ];
        if (getenv('WP_MULTISITE') === '1') {
            define('MULTISITE', true);
            define('SUBDOMAIN_INSTALL', false);
            $GLOBALS['base'] = '/';
        }

        tests_add_filter('muplugins_loaded', static function (): void {
            $GLOBALS['wpdb']->query('SET autocommit = 0;');
            $GLOBALS['wpdb']->query('START TRANSACTION;');
        });
        tests_add_filter('shutdown', static function (): void {
            $GLOBALS['wpdb']->query('ROLLBACK;');
        });
        tests_add_filter(
            'pre_option_active_plugins',
            static fn(): array => ['zminna/zminna.php'],
        );
        // as a plugin that WordPress includes right after the main file
        tests_add_filter('plugin_loaded', static function (): void {
            add_filter('doing_it_wrong_trigger_error', '__return_false');
            $GLOBALS['earlyText'] = zminna()->replace(
                '((zminna source=zminna-test/package key=quantity /))',
                Polunich\Zminna\Replacement\Domain\TextKind::PlainText,
            );
            remove_filter('doing_it_wrong_trigger_error', '__return_false');
        });
        tests_add_filter(
            'zminna_register',
            static function (object $registry): void {
                $registry->registerSource(
                    new class implements
                        Polunich\Zminna\Source\Application\Source
                    {
                        public function name(): string
                        {
                            return 'zminna-test/package';
                        }

                        public function requestDataKeys(): array
                        {
                            return [];
                        }

                        public function results(
                            Polunich\Zminna\Source\Domain\Lookup\Lookup $lookup,
                        ): array {
                            return array_map(
                                static fn(): Result => Result::withValue('12'),
                                $lookup->argumentSets(),
                            );
                        }
                    },
                );
            },
        );

        require ABSPATH . 'wp-settings.php';

        wp_set_current_user(wp_insert_user([
            'user_login' => 'zminna-package-editor',
            'user_pass' => 'password',
            'role' => 'editor',
        ]));

        file_put_contents($reportFile, json_encode([
            'compositionRootFile' => (new ReflectionClass(
                'Polunich\Zminna\CompositionRoot',
            ))->getFileName(),
            'classLoaderFile' => (new ReflectionClass(
                'Composer\Autoload\ClassLoader',
            ))->getFileName(),
            'isTestingDeclared' => class_exists(
                'PHPUnit\Framework\TestCase',
            ),
            'text' => zminna()->replace(
                'quantity: ((zminna source=zminna-test/package key=quantity'
                    . ' /)), ((zminna source=zminna-test/package key=quantity))'
                    . 'none((/zminna))',
                Polunich\Zminna\Replacement\Domain\TextKind::Html,
            ),
            'earlyText' => $GLOBALS['earlyText'],
            'routeStatus' => rest_do_request('/zminna/v1/sources')
                ->get_status(),
            'libraryClasses' => array_values(array_filter(
                get_declared_classes(),
                static fn(string $name): bool
                    => str_contains($name, 'WpJsonApi\\JsonApi'),
            )),
        ]));
        PHP;

    private string $directory = '';

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/zminna-package-'
            . bin2hex(random_bytes(8));
    }

    protected function tearDown(): void
    {
        FileTree::remove($this->directory);
    }

    #[Test]
    public function replacesATagInWordPressFromThePackage(): void
    {
        $package = $this->directory . '/plugins/zminna';
        Package::build($package);
        file_put_contents($this->directory . '/script.php', self::SCRIPT);
        $reportFile = $this->directory . '/report.json';

        $process = Process::run([
            PHP_BINARY,
            $this->directory . '/script.php',
            __DIR__ . '/Harness/wp-tests-config.php',
            getenv('WP_PHPUNIT__DIR') . '/includes/functions.php',
            $this->directory . '/plugins',
            $reportFile,
        ]);

        self::assertSame(0, $process->exitCode, $process->output);
        self::assertSame('', $process->output);
        self::assertSame('', $process->errorOutput);
        $report = json_decode((string) file_get_contents($reportFile), true);
        self::assertSame(
            [
                'compositionRootFile' => realpath(
                    $package . '/source/CompositionRoot.php',
                ),
                'classLoaderFile' => realpath(
                    $package . '/vendor/composer/ClassLoader.php',
                ),
                'isTestingDeclared' => false,
                'text' => 'quantity: 12, 12',
                'earlyText' => '((zminna source=zminna-test/package'
                    . ' key=quantity /))',
                'routeStatus' => 200,
                'libraryClasses' => [
                    'Polunich\Zminna\Vendor\Polunich\WpJsonApi\JsonApi',
                ],
            ],
            $report,
        );
    }

    #[Test]
    public function addsOnlyThePackagesThatItShipsToTheExportedEntries(): void
    {
        $package = $this->directory . '/zminna';
        Package::build($package);

        $entries = array_values(array_diff(
            (array) scandir($package),
            ['.', '..'],
        ));
        $expected = [...Package::ENTRIES, 'vendor', 'vendor-prefixed'];
        sort($expected);

        self::assertSame($expected, $entries);
    }

    /**
     * `git archive` leaves out a file or a directory
     * whose attribute `export-ignore` is set,
     * and the files below such a directory.
     * the files that git would track count as well,
     * so that an untracked one shows before it is staged
     */
    #[Test]
    public function holdsTheEntriesThatGitArchiveExports(): void
    {
        $paths = self::nulSeparated(
            self::git([
                'ls-files',
                '-z',
                '--cached',
                '--others',
                '--exclude-standard',
            ]),
        );
        $rootEntries = [];
        $innerPaths = [];

        foreach ($paths as $path) {
            $rootEntry = explode('/', $path, 2)[0];
            $rootEntries[$rootEntry] = true;

            if (!in_array($rootEntry, Package::ENTRIES, true)) {
                continue;
            }

            $inner = $path;

            while ($inner !== $rootEntry) {
                $innerPaths[$inner] = true;
                $inner = dirname($inner);
            }
        }

        $ignored = self::exportIgnored([
            ...array_keys($rootEntries),
            ...array_keys($innerPaths),
        ]);
        $exported = array_values(
            array_diff(array_keys($rootEntries), $ignored),
        );
        sort($exported);
        $entries = Package::ENTRIES;
        sort($entries);

        self::assertSame($entries, $exported);
        self::assertSame([], array_values(array_intersect(
            $ignored,
            array_keys($innerPaths),
        )));
    }

    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    /**
     * which of the paths have the attribute `export-ignore` set,
     * read from the `.gitattributes` files of the checkout,
     * as `git archive` reads those of the tree it exports
     *
     * @param list<string> $paths
     * @return list<string>
     */
    private static function exportIgnored(array $paths): array
    {
        $fields = self::nulSeparated(self::git(
            ['check-attr', '-z', '--stdin', 'export-ignore'],
            implode("\0", $paths) . "\0",
        ));
        $ignored = [];

        foreach (array_chunk($fields, 3) as $field) {
            if (($field[2] ?? '') === 'set') {
                $ignored[] = $field[0];
            }
        }

        return $ignored;
    }

    /**
     * @return list<string>
     */
    private static function nulSeparated(string $output): array
    {
        return $output === '' ? [] : explode("\0", rtrim($output, "\0"));
    }

    /**
     * runs git in the root of the checkout and returns its output;
     * a failure fails the test
     *
     * @param list<string> $arguments
     */
    private static function git(array $arguments, string $input = ''): string
    {
        $process = Process::run(['git', ...$arguments], $input, self::root());
        self::assertSame(0, $process->exitCode, $process->errorOutput);

        return $process->output;
    }
}
