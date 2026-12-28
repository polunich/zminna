<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * the header of the main file as WordPress reads it, against `readme.txt`,
 * which the plugin directory of wordpress.org reads, and `composer.json`
 */
final class MainFileTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }

    #[Test]
    public function declaresTheVersionsOfTheReadme(): void
    {
        $header = self::header();
        $readme = self::readmeFields();

        self::assertSame($readme['stable tag'], $header['Version']);
        self::assertSame(
            $readme['requires at least'],
            $header['RequiresWP'],
        );
        self::assertSame($readme['requires PHP'], $header['RequiresPHP']);
    }

    #[Test]
    public function describesItsVersionInTheChangelog(): void
    {
        self::assertContains(
            self::header()['Version'],
            self::changelogVersions(),
        );
    }

    #[Test]
    public function requiresThePhpOfTheManifest(): void
    {
        $php = self::header()['RequiresPHP'];

        self::assertSame('>=' . $php, self::manifestValue('require', 'php'));
        self::assertSame(
            $php . '.0',
            self::manifestValue('config', 'platform', 'php'),
        );
    }

    /**
     * PHPStan reports a function that a later WordPress adds
     * only where it reads the stubs of the lowest WordPress
     * that the plugin runs on
     */
    #[Test]
    public function requiresTheWordPressOfTheStubs(): void
    {
        $version = self::manifestValue(
            'require-dev',
            'php-stubs/wordpress-stubs',
        );

        self::assertIsString($version);
        self::assertStringStartsWith(
            self::header()['RequiresWP'] . '.',
            $version,
        );
    }

    #[Test]
    public function claimsTestsUpToTheWordPressItRunsOn(): void
    {
        $version = implode(
            '.',
            array_slice(explode('.', get_bloginfo('version')), 0, 2),
        );

        self::assertTrue(version_compare(
            $version,
            self::readmeFields()['tested up to'],
            '<=',
        ));
    }

    #[Test]
    public function describesThePluginWithinTheLimitsOfTheDirectory(): void
    {
        $header = self::header();

        self::assertSame('Zminna', $header['Name']);
        self::assertSame('zminna', $header['TextDomain']);
        self::assertLessThan(140, strlen($header['Description']));
        self::assertLessThanOrEqual(150, strlen(self::shortDescription()));
        self::assertSame($header['Description'], self::shortDescription());
    }

    /**
     * the fields of the header that hold text
     *
     * @return array<string, string>
     */
    private static function header(): array
    {
        return array_filter(
            get_plugin_data(self::root() . '/zminna.php', false, false),
            is_string(...),
        );
    }

    /**
     * the fields of the header of `readme.txt`,
     * between its title and its short description
     *
     * @return array<string, string>
     */
    private static function readmeFields(): array
    {
        $fields = [];

        foreach (array_slice(self::readmeLines(), 1) as $line) {
            if ($line === '') {
                break;
            }

            [$name, $value] = explode(':', $line, 2) + [1 => ''];
            $fields[$name] = trim($value);
        }

        return $fields;
    }

    /**
     * the line that follows the header of `readme.txt`
     */
    private static function shortDescription(): string
    {
        $lines = self::readmeLines();
        $end = array_search('', $lines, true);
        self::assertIsInt($end);

        return $lines[$end + 1] ?? '';
    }

    /**
     * the versions that the changelog of `readme.txt` describes,
     * each in a section of its own
     *
     * @return list<string>
     */
    private static function changelogVersions(): array
    {
        $lines = self::readmeLines();
        $start = array_search('== changelog ==', $lines, true);
        self::assertIsInt($start);
        $versions = [];

        foreach (array_slice($lines, $start + 1) as $line) {
            if (preg_match('/\A= (\S+) =\z/', $line, $section) === 1) {
                $versions[] = $section[1];
            }
        }

        return $versions;
    }

    /**
     * @return list<string>
     */
    private static function readmeLines(): array
    {
        $lines = file(self::root() . '/readme.txt', FILE_IGNORE_NEW_LINES);
        self::assertIsArray($lines);

        return $lines;
    }

    /**
     * the value of `composer.json` under the keys, one in another
     */
    private static function manifestValue(string ...$keys): mixed
    {
        $value = json_decode(
            (string) file_get_contents(self::root() . '/composer.json'),
            true,
        );

        foreach ($keys as $key) {
            self::assertIsArray($value);
            $value = $value[$key] ?? null;
        }

        return $value;
    }

    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }
}
