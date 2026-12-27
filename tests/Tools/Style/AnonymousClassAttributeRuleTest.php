<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Style;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Tools\Style\AnonymousClassAttributeRule;
use Polunich\Zminna\Tools\Style\TextReader;

/**
 * @extends RuleTestCase<AnonymousClassAttributeRule>
 */
final class AnonymousClassAttributeRuleTest extends RuleTestCase
{
    private const MESSAGE = 'the attributes of an anonymous class and its'
        . ' class keyword, after readonly where the class has it, must each'
        . ' open one of the lines after new, indented once'
        . ' (PER Coding Style 8).';

    #[Test]
    public function refusesAttributesThatDoNotStandOnTheLinesAfterNew(): void
    {
        $this->analyse([__DIR__ . '/data/anonymous.php'], [
            [self::MESSAGE, 33],
            [self::MESSAGE, 34],
            [self::MESSAGE, 36],
            [self::MESSAGE, 39],
            [self::MESSAGE, 42],
            [self::MESSAGE, 46],
            [self::MESSAGE, 51],
            [self::MESSAGE, 59],
            [self::MESSAGE, 61],
        ]);
    }

    protected function getRule(): Rule
    {
        return new AnonymousClassAttributeRule(new TextReader());
    }
}
