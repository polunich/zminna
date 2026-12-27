<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tools\Layout;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * no two namespaces of `source/` depend on each other,
 * directly or around a circle of others,
 * so that each can be read and changed without those that name it.
 * `Areas` orders the layers, and this rule the namespaces inside a layer
 *
 * @implements Rule<CollectedDataNode>
 */
final readonly class NamespaceCycleRule implements Rule
{
    public function getNodeType(): string
    {
        return CollectedDataNode::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $collected = $node->get(NamespaceDependencyCollector::class);
        $dependencies = [];

        foreach ($collected as $lists) {
            foreach (array_merge(...$lists) as [$namespace, $other]) {
                $dependencies[$namespace][] = $other;
            }
        }

        $errors = [];

        foreach ($collected as $file => $lists) {
            foreach (array_merge(...$lists) as [$namespace, $other, $line]) {
                if (!self::leadsTo($dependencies, $other, $namespace)) {
                    continue;
                }

                $errors[] = RuleErrorBuilder::message(sprintf(
                    '%s names %s, which depends on it as well. move what both need to a namespace that names neither.',
                    $namespace,
                    $other,
                ))
                    ->identifier('zminna.layout.cycle')
                    ->file($file)
                    ->line($line)
                    ->build();
            }
        }

        return $errors;
    }

    /**
     * whether the first namespace names the other one,
     * itself or through the namespaces that it names
     *
     * @param array<string, list<string>> $dependencies by namespace,
     *        the others that it names
     */
    private static function leadsTo(
        array $dependencies,
        string $namespace,
        string $other,
    ): bool {
        $visited = [];
        $next = [$namespace];

        while ($next !== []) {
            $current = array_pop($next);

            if ($current === $other) {
                return true;
            }

            if (!isset($visited[$current])) {
                $visited[$current] = true;
                array_push($next, ...$dependencies[$current] ?? []);
            }
        }

        return false;
    }
}
