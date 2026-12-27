<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Names\Reader;

use PHPStan\Rules\Rule;
use PHPStan\Testing\CompositeRule;
use PHPStan\Testing\RuleTestCase;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Tests\Tools\CheckRules;
use Polunich\Zminna\Tests\Tools\Names\Check\CheckSpy;

/**
 * the names that the rules of checks read, as a spy check is given them
 *
 * @extends RuleTestCase<CompositeRule>
 */
final class ReaderTest extends RuleTestCase
{
    private const FIXTURES = 'Polunich\Zminna\Tests\Tools\Names\Data';

    /**
     * the fixture names what `Named.php` declares in each way:
     * by a `use` statement of a class, a function, a constant,
     * a group, a namespace and a group of a function and a constant,
     * by each tag of a docblock that holds a type,
     * by a class constant in a docblock,
     * by a name in the code, qualified and not,
     * and in a closure and an anonymous class.
     * an unqualified function without an import is the one of the namespace
     * where the namespace declares it, and the global one otherwise.
     * a type alias imported beside one of the class itself
     * names the class that it comes from all the same.
     * `@phpstan-require-implements` belongs on a trait, which no rule reads:
     * the fixture has it on a class, where PHPStan resolves it as well
     */
    #[Test]
    public function readsEveryWayOfNaming(): void
    {
        $this->analyse([dirname(__DIR__) . '/data/source/Ways.php'], [
            self::named('class', 'Platform', 7),
            self::named('function', 'helper', 8),
            self::named('constant', 'LIMIT', 9),
            self::named('class', 'Box', 10),
            self::named('class', 'Failure', 10),
            self::named('class', 'Port', 11),
            self::read('class', self::FIXTURES . '\Named', 12),
            self::named('class', 'Platform', 14),
            self::named('class', 'Platform', 17),
            self::named('class', 'Platform', 20),
            self::named('class', 'Platform', 23),
            self::named('class', 'Platform', 26),
            self::named('class', 'Platform', 29),
            self::named('class', 'Platform', 32),
            self::named('class', 'Platform', 35),
            self::named('class', 'Platform', 38),
            self::named('class', 'Platform', 41),
            self::named('class', 'Platform', 44),
            self::named('class', 'Box', 47),
            self::named('class', 'Platform', 47),
            self::named('class', 'Box', 48),
            self::read('class', 'IteratorAggregate', 50),
            self::named('class', 'Platform', 50),
            self::named('class', 'Platform', 53),
            self::named('class', 'Platform', 56),
            self::named('class', 'Helping', 61),
            self::named('class', 'Platform', 61),
            self::named('class', 'Helping', 62),
            self::named('class', 'Platform', 67),
            self::read('constant', 'null', 68),
            self::named('class', 'Port', 70),
            self::named('class', 'Platform', 72),
            self::named('class', 'Box', 73),
            self::named('function', 'helper', 74),
            self::named('function', 'helper', 75),
            self::read('function', self::FIXTURES . '\kind', 76),
            self::read('function', 'strlen', 77),
            self::named('constant', 'LIMIT', 79),
            self::named('constant', 'LIMIT', 80),
            self::read('constant', 'PHP_INT_SIZE', 81),
            self::named('class', 'Platform', 84),
            self::named('class', 'Platform', 87),
            self::named('class', 'Platform', 90),
            self::read('class', 'Closure', 91),
            self::named('class', 'Platform', 93),
            self::read('class', 'stdClass', 96),
            self::named('class', 'Failure', 99),
            self::named('class', 'Box', 102),
            self::named('class', 'Platform', 102),
            self::named('class', 'Platform', 105),
            self::named('class', 'Platform', 110),
            self::named('class', 'Platform', 115),
            self::read('constant', 'null', 116),
            self::read('class', 'Closure', 118),
            self::named('class', 'Port', 120),
            self::read('class', 'stdClass', 123),
            self::named('class', 'Port', 129),
            self::named('function', 'helper', 135),
            self::named('constant', 'LIMIT', 135),
            self::named('class', 'Port', 137),
            self::named('class', 'Platform', 140),
            self::named('class', 'Platform', 143),
            self::named('class', 'Platform', 146),
        ]);
    }

    /**
     * the docblocks of a class, a constructor and its promoted property,
     * a method and a closure in it,
     * a case and a constant of an enumeration,
     * a function and the global code of a namespace,
     * each read where it stands:
     * the template of a method and the type alias of a class resolve,
     * and a tag that holds no type, as `@see`, gives no name
     */
    #[Test]
    public function readsEachDocblockWhereItStands(): void
    {
        $this->analyse([dirname(__DIR__) . '/data/source/Scopes.php'], [
            self::named('class', 'Platform', 7),
            self::named('class', 'Platform', 9),
            self::named('class', 'Platform', 14),
            self::named('class', 'Platform', 18),
            self::read('constant', 'null', 19),
            self::named('class', 'Platform', 30),
            self::named('class', 'Platform', 37),
            self::named('class', 'Platform', 46),
            self::read('constant', 'null', 47),
            self::named('class', 'Platform', 50),
            self::read('class', 'stdClass', 53),
            self::named('class', 'Platform', 56),
            self::read('function', self::FIXTURES . '\scoped', 57),
        ]);
    }

    /**
     * each name carries the namespace of the code that names it,
     * in a file of several blocks, the global one among them,
     * and in a file without a namespace
     */
    #[Test]
    public function readsTheCodeOfEachNamespaceInIt(): void
    {
        $this->analyse([
            dirname(__DIR__) . '/data/source/Namespaces.php',
            dirname(__DIR__) . '/data/source/global.php',
        ], [
            self::named('class', 'Port', 5, ''),
            self::named('class', 'Port', 8, self::FIXTURES . '\First'),
            self::read('class', 'stdClass', 8, ''),
            self::read(
                'class',
                'LogicException',
                10,
                self::FIXTURES . '\First',
            ),
            self::named('class', 'Box', 18, self::FIXTURES . '\Second'),
            self::named('class', 'Box', 20, self::FIXTURES . '\Second'),
            self::named('class', 'Port', 26, ''),
            self::read('class', 'LogicException', 28, ''),
        ]);
    }

    /**
     * a name in a type of a docblock counts as a global constant
     * where PHPStan reads it as one: written in capitals, digits
     * and underscores, and declared in the namespace, under an import or,
     * after these, in the global namespace.
     * it counts in any type of the tag and as the base of a generic type,
     * and once where a docblock names it twice.
     *
     * the key of a shape, an argument of a Doctrine annotation
     * and the name of a template, a type alias, a class or a keyword
     * are no constants, but for `NULL`, which PHP declares as one.
     * the template of a callable type counts to the end of that type.
     *
     * a name in small letters, an undeclared name
     * and the class that a type alias is imported from stay classes.
     * in a default value of a method tag, a name counts as code names it
     */
    #[Test]
    public function readsTheConstantsThatTheTypesOfADocblockName(): void
    {
        $this->analyse([dirname(__DIR__) . '/data/source/Constants.php'], [
            self::read('class', 'names_lower', 13, ''),
            self::read('class', self::FIXTURES . '\Named', 18),
            self::named('constant', 'LIMIT', 20),
            self::read('constant', 'PHP_INT_SIZE', 26),
            self::read('constant', self::FIXTURES . '\NAMES_TWIN', 29),
            self::named('constant', 'LIMIT', 32),
            self::named('constant', 'LIMIT', 35),
            self::read('constant', 'PHP_INT_SIZE', 38),
            self::read('constant', 'PHP_EOL', 41),
            self::read('constant', 'NAMES_ITEM', 56),
            self::read('constant', 'PHP_EOL', 62),
            self::read('class', 'NAMES_SHARED', 65),
            self::read('class', self::FIXTURES . '\NO_SUCH_NAME', 68),
            self::read('constant', 'NULL', 74),
            self::read('class', self::FIXTURES . '\NAMES_ITEM', 96),
            self::named('constant', 'LIMIT', 106),
            self::read('constant', 'NO_SUCH_CONSTANT', 106),
            self::read('constant', 'NO_SUCH_GLOBAL', 106),
            self::read('constant', 'PHP_INT_SIZE', 106),
            self::read('constant', 'ENT_HTML5', 115),
        ]);
    }

    protected function getRule(): Rule
    {
        return CheckRules::running(
            self::getContainer(),
            [new CheckSpy('read', dirname(__DIR__) . '/data/source')],
        );
    }

    /**
     * the error of the spy for a name, read in the namespace,
     * or in the global one for ''
     *
     * @return array{string, int}
     */
    private static function read(
        string $kind,
        string $name,
        int $line,
        string $namespace = self::FIXTURES,
    ): array {
        return [
            sprintf(
                'read: %s %s in %s',
                $kind,
                $name,
                $namespace === '' ? 'the global namespace' : $namespace,
            ),
            $line,
        ];
    }

    /**
     * the error of the spy for a name that `Named.php` declares
     *
     * @return array{string, int}
     */
    private static function named(
        string $kind,
        string $name,
        int $line,
        string $namespace = self::FIXTURES,
    ): array {
        return self::read(
            $kind,
            self::FIXTURES . '\Named\\' . $name,
            $line,
            $namespace,
        );
    }
}
