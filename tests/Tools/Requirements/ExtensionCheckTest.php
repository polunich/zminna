<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Requirements;

use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Testing\CompositeRule;
use PHPStan\Testing\RuleTestCase;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Tests\Tools\CheckRules;
use Polunich\Zminna\Tools\Names\Declarations;
use Polunich\Zminna\Tools\Requirements\ExtensionCheck;
use Polunich\Zminna\Tools\Requirements\PackageCode;
use Polunich\Zminna\Tools\Requirements\Stubs;

/**
 * @extends RuleTestCase<CompositeRule>
 */
final class ExtensionCheckTest extends RuleTestCase
{
    /**
     * the fixture names a function, a class, an interface, an enumeration
     * or a constant of each core extension,
     * names of extensions that a build may leave out,
     * of a plugin that `plugin.php` declares, and of the package,
     * a function that PHPStan knows from its own map of functions
     * and the stubs of PhpStorm do not declare,
     * and a function and a class written in another case
     * than the stubs write them.
     * a docblock names classes of an extension that a build may leave out
     * and of a core one
     */
    #[Test]
    public function refusesTheNamesOfExtensionsThatABuildMayLeaveOut(): void
    {
        $this->analyse([
            __DIR__ . '/data/source/Calls.php',
            __DIR__ . '/data/plugin.php',
        ], [
            self::refused('class', 'DOMDocument', 'dom', 7),
            self::refused('function', 'ctype_digit', 'ctype', 9),
            self::refused('function', 'ctype_digit', 'ctype', 36),
            self::refused('function', 'filter_var', 'filter', 37),
            self::refused('constant', 'FILTER_VALIDATE_INT', 'filter', 37),
            self::refused('function', 'mb_strlen', 'mbstring', 38),
            self::refused('class', 'DOMDocument', 'dom', 39),
            self::refused('function', 'imap_open', 'imap', 40),
            self::refused('constant', 'OP_READONLY', 'imap', 40),
            [
                'the code names the function apd_breakpoint of PHP, which the'
                    . ' stubs of PhpStorm do not declare, so the extension that'
                    . ' declares it is unknown; name one that the stubs'
                    . ' declare.',
                41,
            ],
            self::refused('function', 'Ctype_Alpha', 'ctype', 42),
            self::refused('class', 'domdocument', 'dom', 43),
            self::refused('class', 'DOMElement', 'dom', 51),
            self::refused('class', 'DOMNode', 'dom', 51),
        ]);
    }

    /**
     * the fixture imports a class of the extension that it is given,
     * names classes of it in its code and in a docblock,
     * and calls a function of another extension
     */
    #[Test]
    public function leavesAFileTheNamesOfTheExtensionThatItIsGiven(): void
    {
        $this->analyse([__DIR__ . '/data/source/Markup.php'], [
            self::refused('function', 'mb_strlen', 'mbstring', 18),
        ]);
    }

    #[Test]
    public function checksTheFilesOfThePackageOutsideTheSource(): void
    {
        $this->analyse([
            __DIR__ . '/data/package.php',
            __DIR__ . '/data/plugin.php',
        ], [
            self::refused('function', 'mb_strlen', 'mbstring', 5),
            self::refused('class', 'DOMNode', 'dom', 13),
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
            new ExtensionCheck(
                new PackageCode(
                    [__DIR__ . '/data/source'],
                    [__DIR__ . '/data/package.php'],
                ),
                new Declarations(
                    self::getContainer()->getByType(ReflectionProvider::class),
                ),
                new Stubs(),
                ['dom' => [__DIR__ . '/data/source/Markup.php']],
            ),
        ]);
    }

    /**
     * the error for a name of the extension
     *
     * @return array{string, int}
     */
    private static function refused(
        string $kind,
        string $name,
        string $extension,
        int $line,
    ): array {
        return [
            sprintf(
                'the code names the %s %s of the extension %s, which a build of'
                    . ' PHP may leave out; only a file that extensionFiles in'
                    . ' phpstan.dist.neon lists for it may name it.',
                $kind,
                $name,
                $extension,
            ),
            $line,
        ];
    }
}
