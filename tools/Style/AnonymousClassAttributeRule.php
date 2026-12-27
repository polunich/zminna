<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tools\Style;

use PhpParser\Node;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Stmt\Class_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * the attributes of an anonymous class stand on the lines after `new`,
 * indented once, with no blank line between them,
 * and the `class` keyword, or `readonly class`,
 * opens the line after the last one, with the same indent
 * (PER Coding Style 3.1, sections 8 and 12.2;
 * an indent is 4 spaces, section 2.4)
 *
 * @implements Rule<New_>
 */
final readonly class AnonymousClassAttributeRule implements Rule
{
    private const INDENT = '    ';

    public function __construct(private TextReader $textReader) {}

    public function getNodeType(): string
    {
        return New_::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $class = $node->class;

        if (
            !$class instanceof Class_
            || $class->attrGroups === []
            || $this->isLaidOut($scope->getFile(), $node, $class)
        ) {
            return [];
        }

        return [
            RuleErrorBuilder::message(
                'the attributes of an anonymous class and its class keyword, after readonly where the class has it, must each open one of the lines after new, indented once (PER Coding Style 8).',
            )
                ->identifier('zminna.style.anonymousClassAttribute')
                ->build(),
        ];
    }

    /**
     * whether `new` ends its line,
     * and each attribute block and then the `class` keyword,
     * or `readonly class`, opens the next line, indented once from `new`.
     * the parser starts the class at its first attribute,
     * so its keywords are found after the last one
     */
    private function isLaidOut(string $file, New_ $new, Class_ $class): bool
    {
        $text = $this->textReader->text($file);
        $newEnd = $new->getStartFilePos() + strlen('new');
        $firstGroup = $class->attrGroups[0];

        if (
            preg_match(
                '/\A[ \t]*\n[ \t]*\z/',
                substr(
                    $text,
                    $newEnd,
                    $firstGroup->getStartFilePos() - $newEnd,
                ),
            ) !== 1
        ) {
            return false;
        }

        $indentation = $this->textReader->indentationAt(
            $file,
            $new->getStartFilePos(),
        ) . self::INDENT;
        $line = $new->getStartLine();
        $lastGroup = $firstGroup;

        foreach ($class->attrGroups as $group) {
            if (
                $group->getStartLine() !== $line + 1
                || !$this->opensLineAt(
                    $file,
                    $group->getStartFilePos(),
                    $indentation,
                )
            ) {
                return false;
            }

            $line = $group->getEndLine();
            $lastGroup = $group;
        }

        $groupEnd = $lastGroup->getEndFilePos() + 1;
        $space = substr($text, $groupEnd, strspn($text, " \t\r\n", $groupEnd));
        $keyword = $groupEnd + strlen($space);
        $keywords = $class->isReadonly() ? 'readonly class' : 'class';

        return substr_count($space, "\n") === 1
            && substr($text, $keyword, strlen($keywords)) === $keywords
            && $this->opensLineAt($file, $keyword, $indentation);
    }

    private function opensLineAt(
        string $file,
        int $offset,
        string $indentation,
    ): bool {
        return $this->textReader->opensLine($file, $offset)
            && $this->textReader->indentationAt($file, $offset)
                === $indentation;
    }
}
