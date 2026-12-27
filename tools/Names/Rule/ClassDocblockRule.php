<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tools\Names\Rule;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use Polunich\Zminna\Tools\Names\Check\Checks;

/**
 * runs the checks of names over the docblock of each class,
 * interface and enumeration of the files that one of them covers,
 * read in the scope inside it,
 * where its own templates and type aliases resolve
 *
 * @implements Rule<InClassNode>
 */
final readonly class ClassDocblockRule implements Rule
{
    public function __construct(
        private Checks $checks,
    ) {}

    public function getNodeType(): string
    {
        return InClassNode::class;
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
