<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tools\Layout;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Node\FileNode;
use Polunich\Zminna\Tools\Names\Reader\Reader;
use Polunich\Zminna\Tools\SourceDirectory;

/**
 * collects the namespaces of the package
 * that the code of each file of `source/` names:
 * for each pair of a namespace and another one that it names,
 * both and the line of the first such name
 *
 * @implements Collector<FileNode, list<array{string, string, int}>>
 */
final readonly class NamespaceDependencyCollector implements Collector
{
    public function __construct(
        private SourceDirectory $sourceDirectory,
        private Reader $reader,
        private Areas $areas,
    ) {}

    public function getNodeType(): string
    {
        return FileNode::class;
    }

    /**
     * @return list<array{string, string, int}>|null
     */
    public function processNode(Node $node, Scope $scope): ?array
    {
        if (!$this->sourceDirectory->holds($scope->getFile())) {
            return null;
        }

        $dependencies = [];

        foreach ($this->reader->referencesInCode($node) as $reference) {
            $other = self::namespaceOf($reference->name);

            if (
                $other !== $reference->namespace
                && $this->areas->holds($reference->name)
            ) {
                $dependencies["{$reference->namespace} {$other}"]
                    ??= [$reference->namespace, $other, $reference->line];
            }
        }

        return $dependencies === [] ? null : array_values($dependencies);
    }

    private static function namespaceOf(string $name): string
    {
        $last = strrpos($name, '\\');

        return $last === false ? '' : substr($name, 0, $last);
    }
}
