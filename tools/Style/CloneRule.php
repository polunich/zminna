<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tools\Style;

use PhpParser\Node;
use PhpParser\Node\Expr\Clone_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * `clone` is written as a call, its operand in parentheses
 * right after the keyword, with no space before them
 * (PER Coding Style 3.1, section 4.7)
 *
 * @implements Rule<Clone_>
 */
final readonly class CloneRule implements Rule
{
    public function __construct(private TextReader $textReader) {}

    public function getNodeType(): string
    {
        return Clone_::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $start = $node->getStartFilePos();
        $code = substr(
            $this->textReader->text($scope->getFile()),
            $start,
            $node->getEndFilePos() - $start + 1,
        );

        if (self::isCall($code)) {
            return [];
        }

        return [
            RuleErrorBuilder::message(
                'clone must take its operand in parentheses right after the keyword, as in clone($a) (PER Coding Style 4.7).',
            )
                ->identifier('zminna.style.clone')
                ->build(),
        ];
    }

    /**
     * whether the code of the expression is `clone(`, its operand
     * and the parenthesis that closes the one after the keyword
     */
    private static function isCall(string $code): bool
    {
        $tokens = array_slice(token_get_all('<?php ' . $code), 1);

        if (
            count($tokens) < 3
            || !is_array($tokens[0])
            || $tokens[0][0] !== T_CLONE
            || $tokens[1] !== '('
        ) {
            return false;
        }

        $depth = 0;

        foreach ($tokens as $index => $token) {
            if (is_array($token)) {
                continue;
            }

            if ($token === '(') {
                $depth++;
            } elseif ($token === ')') {
                $depth--;

                if ($depth === 0) {
                    return $index === count($tokens) - 1;
                }
            }
        }

        return false;
    }
}
