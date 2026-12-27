<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Style;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Tools\Style\CloneRule;
use Polunich\Zminna\Tools\Style\TextReader;

/**
 * @extends RuleTestCase<CloneRule>
 */
final class CloneRuleTest extends RuleTestCase
{
    private const MESSAGE = 'clone must take its operand in parentheses right'
        . ' after the keyword, as in clone($a) (PER Coding Style 4.7).';

    #[Test]
    public function refusesACloneWithoutItsOperandInParentheses(): void
    {
        $this->analyse([__DIR__ . '/data/clone.php'], [
            [self::MESSAGE, 14],
            [self::MESSAGE, 15],
            [self::MESSAGE, 16],
            [self::MESSAGE, 18],
        ]);
    }

    protected function getRule(): Rule
    {
        return new CloneRule(new TextReader());
    }
}
