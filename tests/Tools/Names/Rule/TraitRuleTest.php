<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Names\Rule;

use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PHPStan\Type\FileTypeMapper;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Tests\Tools\Names\Check\CheckSpy;
use Polunich\Zminna\Tools\Names\Check\Checks;
use Polunich\Zminna\Tools\Names\Declarations;
use Polunich\Zminna\Tools\Names\Reader\Reader;
use Polunich\Zminna\Tools\Names\Rule\TraitRule;

/**
 * two spy checks: `nested` covers `data/source/nested/`,
 * which holds no trait, and `source` covers `data/source/`
 *
 * @extends RuleTestCase<TraitRule>
 */
final class TraitRuleTest extends RuleTestCase
{
    #[Test]
    public function refusesATraitOfAFileThatACheckCovers(): void
    {
        $this->analyse([dirname(__DIR__) . '/data/source/Traits.php'], [
            [
                'the code declares the trait'
                . ' Polunich\Zminna\Tests\Tools\Names\Data\Declared, which'
                . ' PHPStan reads only in the classes that use it, so the'
                . ' checks of the code would miss its docblocks and its'
                . ' members; declare a class in its place.',
                7,
            ],
        ]);
    }

    #[Test]
    public function leavesATraitOfAFileThatNoCheckCoversAlone(): void
    {
        $this->analyse([dirname(__DIR__) . '/data/outside.php'], []);
    }

    protected function getRule(): Rule
    {
        return new TraitRule(new Checks(
            new Reader(
                self::getContainer()->getByType(FileTypeMapper::class),
                new Declarations(
                    self::getContainer()->getByType(ReflectionProvider::class),
                ),
            ),
            [
                new CheckSpy('nested', dirname(__DIR__) . '/data/source/nested'),
                new CheckSpy('source', dirname(__DIR__) . '/data/source'),
            ],
        ));
    }
}
