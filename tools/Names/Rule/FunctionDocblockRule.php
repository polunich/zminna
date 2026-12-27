<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tools\Names\Rule;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InFunctionNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use Polunich\Zminna\Tools\Names\Check\Checks;

/**
 * runs the checks of names over the docblock of each function
 * of the files that one of them covers,
 * read in the scope inside the function, where its own templates resolve
 *
 * @implements Rule<InFunctionNode>
 */
final readonly class FunctionDocblockRule implements Rule
{
    public function __construct(
        private Checks $checks,
    ) {}

    public function getNodeType(): string
    {
        return InFunctionNode::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        return $this->checks->errorsInDocblock(
            $node->getOriginalNode()->getDocComment(),
            $scope,
        );
    }
}
