<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Style;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Tools\Style\CaseTerminationRule;

/**
 * @extends RuleTestCase<CaseTerminationRule>
 */
final class CaseTerminationRuleTest extends RuleTestCase
{
    private const MESSAGE = 'the last case of a switch must end with break,'
        . ' return or another statement that leaves it (PER Coding Style'
        . ' 5.2).';

    #[Test]
    public function refusesALastCaseThatDoesNotEndTheSwitch(): void
    {
        $this->analyse([__DIR__ . '/data/switch.php'], [
            [self::MESSAGE, 71],
            [self::MESSAGE, 126],
            [self::MESSAGE, 147],
            [self::MESSAGE, 157],
            [self::MESSAGE, 171],
            [self::MESSAGE, 193],
            [self::MESSAGE, 199],
            [self::MESSAGE, 307],
            [self::MESSAGE, 311],
        ]);
    }

    protected function getRule(): Rule
    {
        return new CaseTerminationRule();
    }
}
