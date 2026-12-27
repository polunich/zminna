<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tools\Style;

use PhpParser\Node;
use PhpParser\Node\Expr\Array_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * the opening bracket of an array that spans lines
 * stays on the line of what leads to it
 * (PER Coding Style 3.1, section 11), in every context,
 * as the migration document of PER 3.1 says of that section.
 *
 * an array that is an item of a list split one item per line
 * opens the line of its item:
 * the example of section 11 places a nested array so,
 * and a list of items or arguments split across lines
 * holds one of them per line (sections 11 and 4.7).
 * the bracket opens its line, then, only after `[`, `(` or `,`
 *
 * @implements Rule<Array_>
 */
final readonly class ArrayBracketRule implements Rule
{
    private const LIST_TOKENS = ['[', '(', ','];

    public function __construct(private TextReader $textReader) {}

    public function getNodeType(): string
    {
        return Array_::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $file = $scope->getFile();
        $bracket = $node->getStartFilePos();

        if (
            $node->getAttribute('kind') !== Array_::KIND_SHORT
            || $node->getStartLine() === $node->getEndLine()
            || !$this->textReader->opensLine($file, $bracket)
            || in_array(
                $this->textReader->tokenBefore($file, $bracket),
                self::LIST_TOKENS,
                true,
            )
        ) {
            return [];
        }

        return [
            RuleErrorBuilder::message(
                'the opening bracket of an array on several lines must stand on the line of the code before it (PER Coding Style 11).',
            )
                ->identifier('zminna.style.arrayBracket')
                ->build(),
        ];
    }
}
