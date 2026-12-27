<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tools\Style;

use PhpParser\Node;
use PhpParser\Node\Stmt\Case_;
use PhpParser\Node\Stmt\Switch_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * a case stands on one line, or spreads over several
 * with its condition wrapped in parentheses
 * (PER Coding Style 3.1, section 5.2).
 * a case spreads when its colon lies on a later line than its keyword.
 * PHPStan passes the cases to no rule,
 * so the rule reads them from their `switch`.
 *
 * the keyword opens its line.
 * on one line, the case holds only the keyword, the condition and the colon,
 * and its body starts on the next line.
 * PHP calls `default` a case as well,
 * so its line holds the keyword and the colon alone.
 * a comment counts as content of a line,
 * as PER counts it beside a statement after a closing brace (section 4).
 *
 * over several lines, `case (` opens the condition
 * on the line of the keyword, and the last line holds `):` alone.
 * the lines between hold the condition, with the comments beside it.
 *
 * PHP CS Fixer corrects white space at the end of a line and,
 * where the case stands on one line, the space after the keyword
 * and a `;` in place of the colon, so the rule leaves them to it
 *
 * @implements Rule<Switch_>
 */
final readonly class CaseLineRule implements Rule
{
    private const SEPARATORS = [':', ';'];

    private const LINE_MESSAGE
        = 'the line of a case must hold only the keyword, the condition and the colon (PER Coding Style 5.2).';

    private const SPREAD_MESSAGE
        = 'a case on several lines must open with "case (" and end with a line of "):" alone (PER Coding Style 5.2).';

    public function __construct(private TextReader $textReader) {}

    public function getNodeType(): string
    {
        return Switch_::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $errors = [];

        foreach ($node->cases as $case) {
            foreach ($this->breaches($scope->getFile(), $case) as $message) {
                $errors[] = RuleErrorBuilder::message($message)
                    ->line($case->getStartLine())
                    ->identifier('zminna.style.caseLine')
                    ->build();
            }
        }

        return $errors;
    }

    /**
     * the messages of the rules that the lines of the case break.
     * the colon is the first one after the condition,
     * which may hold a colon of its own
     *
     * @return list<string>
     */
    private function breaches(string $file, Case_ $case): array
    {
        $keyword = $case->getStartFilePos();
        $condition = $case->cond;
        $separator = $this->textReader->offsetOfToken(
            $file,
            $condition === null ? $keyword : $condition->getEndFilePos() + 1,
            self::SEPARATORS,
        );

        if ($separator === null) {
            return [];
        }

        $isSpread = $this->textReader->hasLineBreakBetween(
            $file,
            $keyword,
            $separator,
        );
        $breaches = [];

        if (
            !$this->textReader->opensLine($file, $keyword)
            || (
                !$isSpread
                && (
                    $this->textReader->hasCommentBetween(
                        $file,
                        $keyword,
                        $separator,
                    )
                    || !$this->textReader->closesLine($file, $separator + 1)
                )
            )
        ) {
            $breaches[] = self::LINE_MESSAGE;
        }

        if ($isSpread && !$this->isWrapped($file, $case, $separator)) {
            $breaches[] = self::SPREAD_MESSAGE;
        }

        return $breaches;
    }

    /**
     * whether `case (` opens the condition on the line of the keyword,
     * and a line that holds `):` alone closes it
     */
    private function isWrapped(string $file, Case_ $case, int $separator): bool
    {
        $condition = $case->cond;

        if ($condition === null) {
            return false;
        }

        $text = $this->textReader->text($file);
        $keyword = $case->getStartFilePos();
        $conditionStart = $condition->getStartFilePos();
        $opening = $keyword + strlen('case (');
        $lineEnd = $opening + strcspn($text, "\n", $opening);

        return substr($text, $keyword, strlen('case (')) === 'case ('
            && !$this->textReader
                ->hasTokenBetween($file, $opening, $conditionStart)
            && !$this->textReader
                ->hasCommentBetween($file, $opening, $lineEnd)
            && substr($text, $separator - 1, 2) === '):'
            && $this->textReader->opensLine($file, $separator - 1)
            && $this->textReader->closesLine($file, $separator + 1);
    }
}
