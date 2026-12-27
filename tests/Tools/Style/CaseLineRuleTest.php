<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Style;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Tools\Style\CaseLineRule;
use Polunich\Zminna\Tools\Style\TextReader;

/**
 * @extends RuleTestCase<CaseLineRule>
 */
final class CaseLineRuleTest extends RuleTestCase
{
    private const LINE_MESSAGE = 'the line of a case must hold only the'
        . ' keyword, the condition and the colon (PER Coding Style 5.2).';

    private const SPREAD_MESSAGE = 'a case on several lines must open with'
        . ' "case (" and end with a line of "):" alone (PER Coding Style 5.2).';

    #[Test]
    public function refusesACaseThatHoldsMoreThanItsLines(): void
    {
        $this->analyse([__DIR__ . '/data/switch.php'], [
            [self::SPREAD_MESSAGE, 21],
            [self::SPREAD_MESSAGE, 24],
            [self::SPREAD_MESSAGE, 27],
            [self::SPREAD_MESSAGE, 37],
            [self::SPREAD_MESSAGE, 42],
            [self::LINE_MESSAGE, 212],
            [self::LINE_MESSAGE, 214],
            [self::LINE_MESSAGE, 216],
            [self::LINE_MESSAGE, 218],
            [self::LINE_MESSAGE, 218],
            [self::LINE_MESSAGE, 220],
            [self::LINE_MESSAGE, 222],
            [self::LINE_MESSAGE, 224],
            [self::LINE_MESSAGE, 226],
            [self::LINE_MESSAGE, 230],
            [self::LINE_MESSAGE, 242],
            [self::SPREAD_MESSAGE, 250],
            [self::SPREAD_MESSAGE, 254],
            [self::SPREAD_MESSAGE, 259],
            [self::SPREAD_MESSAGE, 262],
            [self::SPREAD_MESSAGE, 266],
            [self::SPREAD_MESSAGE, 271],
            [self::LINE_MESSAGE, 274],
            [self::LINE_MESSAGE, 278],
            [self::LINE_MESSAGE, 282],
            [self::LINE_MESSAGE, 286],
            [self::LINE_MESSAGE, 289],
            [self::SPREAD_MESSAGE, 291],
        ]);
    }

    #[Test]
    public function leavesTrailingWhiteSpaceToPhpCsFixer(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'zminna-case-line');
        self::assertIsString($file);

        try {
            file_put_contents(
                $file,
                "<?php\n\nswitch (\$argc) {\n"
                . "    case 1: \t\n        break;\n}\n",
            );
            $this->analyse([$file], []);
        } finally {
            unlink($file);
        }
    }

    protected function getRule(): Rule
    {
        return new CaseLineRule(new TextReader());
    }
}
