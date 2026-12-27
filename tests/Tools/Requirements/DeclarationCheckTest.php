<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Requirements;

use PHPStan\Php\PhpVersion;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Testing\CompositeRule;
use PHPStan\Testing\RuleTestCase;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Tests\Tools\CheckRules;
use Polunich\Zminna\Tools\Names\Declarations;
use Polunich\Zminna\Tools\Requirements\DeclarationCheck;
use Polunich\Zminna\Tools\Requirements\InstalledPackages;
use Polunich\Zminna\Tools\Requirements\PackageCode;
use Polunich\Zminna\Tools\Requirements\RuntimePackages;

/**
 * the analysis of these tests reads the code for PHP 8.1,
 * so that a constant of PHP 8.2 is one that only the PHP of the tests
 * declares, on every version that runs them
 *
 * @extends RuleTestCase<CompositeRule>
 */
final class DeclarationCheckTest extends RuleTestCase
{
    /**
     * a site declares the names of the fixture itself, of `package.php`,
     * of PHP, of the stubs of WordPress, which `wordpress.php` stands for,
     * and of a package of `vendor` that the plugin ships.
     *
     * it does not declare the names of a plugin, in `plugin.php`,
     * of the tests, of the packages of development, one of them in `vendor`,
     * a constant of PHP 8.2, a constant of WordPress
     * that only the configuration of the tests declares,
     * and a class that only the process of the tests declares, without a file.
     *
     * the fixture names them in its code, by a `use` statement
     * and in a docblock, and one function twice on one line, which counts once.
     * it also names what the analysis does not resolve,
     * which the check leaves to PHPStan
     */
    #[Test]
    public function refusesTheNamesThatNoSiteDeclares(): void
    {
        if (!class_exists('Acme_Evaluated', false)) {
            eval('final class Acme_Evaluated {}');
        }

        $this->analyse([
            __DIR__ . '/data/source/Declarations.php',
            __DIR__ . '/data/wordpress.php',
            __DIR__ . '/data/plugin.php',
            __DIR__ . '/data/tests-config.php',
            __DIR__ . '/data/package.php',
            __DIR__ . '/data/vendor/acme/library/Client.php',
            __DIR__ . '/data/vendor/acme/tool/Helper.php',
        ], [
            self::refused('class', 'PHPUnit\Framework\Assert', 7),
            self::declaredByTheProcess('constant', 'DATE_ISO8601_EXPANDED', 29),
            self::refused('constant', 'DAY_IN_SECONDS', 30),
            self::refused('class', 'PHPUnit\Framework\Assert', 31),
            self::refused('class', StubsTest::class, 32),
            self::refused('class', 'Acme_Plugin', 33),
            self::refused('function', 'acme_function', 34),
            self::refused('constant', 'ACME_CONSTANT', 35),
            self::refused('function', 'acme_function', 36),
            self::declaredByTheProcess('class', 'Acme_Evaluated', 40),
            self::refused('class', 'Acme\Tool\Helper', 43),
            self::refused('class', 'PHPUnit\Framework\TestCase', 47),
            self::refused('constant', 'ACME_CONSTANT', 47),
            self::refused('function', 'acme_function', 6),
            self::refused('class', 'PHPUnit\Framework\TestCase', 13),
        ]);
    }

    #[Test]
    public function checksTheFilesOfThePackageOutsideTheSource(): void
    {
        $this->analyse([
            __DIR__ . '/data/package.php',
            __DIR__ . '/data/plugin.php',
        ], [
            self::refused('function', 'acme_function', 6),
            self::refused('class', 'PHPUnit\Framework\TestCase', 13),
        ]);
    }

    #[Test]
    public function leavesTheFilesOutsideThePackageAlone(): void
    {
        $this->analyse([__DIR__ . '/data/plugin.php'], []);
    }

    protected function getRule(): Rule
    {
        return CheckRules::running(self::getContainer(), [
            new DeclarationCheck(
                new PackageCode(
                    [__DIR__ . '/data/source'],
                    [__DIR__ . '/data/package.php'],
                ),
                new RuntimePackages(new InstalledPackages(
                    __DIR__ . '/data/vendor/composer/installed.json',
                )),
                new Declarations(
                    self::getContainer()->getByType(ReflectionProvider::class),
                ),
                self::getContainer()->getByType(PhpVersion::class),
                [__DIR__ . '/data/wordpress.php'],
                '6.5.7',
            ),
        ]);
    }

    /**
     * @return list<string>
     */
    #[\Override]
    public static function getAdditionalConfigFiles(): array
    {
        return [__DIR__ . '/data/php-8-1.neon'];
    }

    /**
     * @return array{string, int}
     */
    private static function refused(
        string $kind,
        string $name,
        int $line,
    ): array {
        return [
            sprintf(
                'the code names the %s %s, which neither PHP, the stubs of'
                . ' WordPress 6.5.7, zminna nor a package that it ships'
                . ' declares.',
                $kind,
                $name,
            ),
            $line,
        ];
    }

    /**
     * @return array{string, int}
     */
    private static function declaredByTheProcess(
        string $kind,
        string $name,
        int $line,
    ): array {
        return [
            sprintf(
                'the code names the %s %s, which PHPStan knows only from the'
                . ' process that runs it, not from PHP 8.1, WordPress 6.5.7,'
                . ' zminna or a package that it ships.',
                $kind,
                $name,
            ),
            $line,
        ];
    }
}
