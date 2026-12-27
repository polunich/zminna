<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Style;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Tools\Style\ArrayBracketRule;
use Polunich\Zminna\Tools\Style\TextReader;

/**
 * @extends RuleTestCase<ArrayBracketRule>
 */
final class ArrayBracketRuleTest extends RuleTestCase
{
    private const MESSAGE = 'the opening bracket of an array on several'
        . ' lines must stand on the line of the code before it'
        . ' (PER Coding Style 11).';

    #[Test]
    public function refusesABracketOnItsOwnLineOutsideAList(): void
    {
        $this->analyse([__DIR__ . '/data/arrays.php'], [
            [self::MESSAGE, 22],
            [self::MESSAGE, 32],
            [self::MESSAGE, 56],
            [self::MESSAGE, 73],
        ]);
    }

    protected function getRule(): Rule
    {
        return new ArrayBracketRule(new TextReader());
    }
}
