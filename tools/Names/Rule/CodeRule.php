<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tools\Names\Rule;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\FileNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use Polunich\Zminna\Tools\Names\Check\Checks;

/**
 * runs the checks of names over the code of each file
 * that one of them covers:
 * the names of its `use` statements and the names that PHP resolves
 *
 * @implements Rule<FileNode>
 */
final readonly class CodeRule implements Rule
{
    public function __construct(
        private Checks $checks,
    ) {}

    public function getNodeType(): string
    {
        return FileNode::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        return $this->checks->errorsInCode($node, $scope);
    }
}
