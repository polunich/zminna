<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tools\Names\Rule;

use PhpParser\Node;
use PhpParser\Node\Stmt\Trait_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use Polunich\Zminna\Tools\Names\Check\Checks;

/**
 * the files that a check of names covers declare no trait.
 * PHPStan reads the body of a trait only in each class that uses it,
 * and not at all when no class uses it.
 * so the checks of names would miss the names of its docblocks,
 * and in `source/` the rules of `tools/PublicApi/`
 * would miss the markers and the types of its members
 *
 * @implements Rule<Trait_>
 */
final readonly class TraitRule implements Rule
{
    public function __construct(
        private Checks $checks,
    ) {}

    public function getNodeType(): string
    {
        return Trait_::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if (!$this->checks->covers($scope->getFile())) {
            return [];
        }

        return [
            RuleErrorBuilder::message(sprintf(
                'the code declares the trait %s, which PHPStan reads only in the classes that use it, so the checks of the code would miss its docblocks and its members; declare a class in its place.',
                $node->namespacedName?->toString()
                    ?? $node->name?->toString()
                    ?? '',
            ))
                ->identifier('zminna.names.trait')
                ->build(),
        ];
    }
}
