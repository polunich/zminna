<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tools\Names\Rule;

use PhpParser\Node;
use PhpParser\Node\Stmt;
use PHPStan\Analyser\Scope;
use PHPStan\Node\VirtualNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use Polunich\Zminna\Tools\Names\Check\Checks;

/**
 * runs the checks of names over the docblock of each node
 * of the files that one of them covers,
 * read in the scope where the node stands.
 * the docblock of a class, a method or a function is read inside it instead,
 * by `ClassDocblockRule`, `MethodDocblockRule` and `FunctionDocblockRule`,
 * so that its own templates and type aliases resolve;
 * this rule passes over the declaration itself.
 * the docblock of a trait is read by no rule,
 * since `TraitRule` refuses every trait of these files
 *
 * @implements Rule<Node>
 */
final readonly class DocblockRule implements Rule
{
    public function __construct(
        private Checks $checks,
    ) {}

    public function getNodeType(): string
    {
        return Node::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if (
            $node instanceof VirtualNode
            || $node instanceof Stmt\ClassLike
            || $node instanceof Stmt\ClassMethod
            || $node instanceof Stmt\Function_
        ) {
            return [];
        }

        return $this->checks->errorsInDocblock(
            $node->getDocComment(),
            $scope,
        );
    }
}
