<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * the local site of `environment/compose.yaml`
 * and `environment/wordpress.Dockerfile`:
 * it runs the WordPress of the integration tests,
 * which `composer.lock` names, and the example source of the README
 */
final class LocalSiteTest extends TestCase
{
    /**
     * the image `wordpress` names the version in its tag, with three numbers:
     * a tag of two numbers moves to each release of its branch.
     * the tags of WP-CLI, which start with `cli`, hold no WordPress
     */
    #[Test]
    public function runsTheWordPressOfComposerLock(): void
    {
        $root = dirname(__DIR__, 2);
        $lock = json_decode(
            (string) file_get_contents($root . '/composer.lock'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        self::assertIsArray($lock);
        self::assertIsArray($lock['packages-dev'] ?? null);
        $versions = [];

        foreach ($lock['packages-dev'] as $package) {
            self::assertIsArray($package);

            if (($package['name'] ?? null) === 'roots/wordpress-no-content') {
                $versions[] = $package['version'] ?? null;
            }
        }

        self::assertCount(1, $versions);
        self::assertIsString($versions[0]);
        $version = substr_count($versions[0], '.') === 1
            ? $versions[0] . '.0'
            : $versions[0];

        preg_match_all(
            '/^FROM\h+wordpress:(\S+)/m',
            (string) file_get_contents(
                $root . '/environment/wordpress.Dockerfile',
            ),
            $matches,
        );
        $tags = array_values(array_filter(
            $matches[1],
            static fn(string $tag): bool => !str_starts_with($tag, 'cli'),
        ));

        self::assertNotSame([], $tags);

        foreach ($tags as $tag) {
            self::assertMatchesRegularExpression(
                '/^' . preg_quote($version, '/') . '(-|$)/',
                $tag,
            );
        }
    }

    /**
     * the block of PHP in the README that declares `PetSource`
     * is the source `petstore/pet` of the local site,
     * which the analysis checks: its `use` statements,
     * then its class, without the docblock of the class
     */
    #[Test]
    public function runsTheExampleSourceOfTheReadme(): void
    {
        $root = dirname(__DIR__, 2);
        $source = (string) file_get_contents(
            $root . '/environment/mu-plugins/petstore/PetSource.php',
        );
        self::assertSame(
            1,
            preg_match('/^(?:use [^\n]+;\n)+/m', $source, $uses),
        );
        $class = strstr($source, 'final class PetSource ');
        self::assertIsString($class);

        preg_match_all(
            '/^```php\n(.*?)^```$/ms',
            (string) file_get_contents($root . '/README.md'),
            $blocks,
        );
        $examples = array_values(array_filter(
            $blocks[1],
            static fn(string $block): bool
                => str_contains($block, 'final class PetSource '),
        ));

        self::assertSame([$uses[0] . "\n" . $class], $examples);
    }
}
