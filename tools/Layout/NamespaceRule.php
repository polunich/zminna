<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tools\Layout;

use PhpParser\Node;
use PhpParser\Node\Stmt\Namespace_;
use PHPStan\Analyser\Scope;
use PHPStan\Node\FileNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use Polunich\Zminna\Tools\SourceDirectory;

/**
 * each namespace that a file of `source/` declares lies in an area.
 * the code of a file that declares none lies in the global namespace,
 * which lies in no area
 *
 * @implements Rule<FileNode>
 */
final readonly class NamespaceRule implements Rule
{
    public function __construct(
        private SourceDirectory $sourceDirectory,
        private Areas $areas,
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
        if (!$this->sourceDirectory->holds($scope->getFile())) {
            return [];
        }

        $errors = [];

        foreach (self::namespaces($node) as $line => $namespace) {
            if ($this->areas->areaOf($namespace) !== null) {
                continue;
            }

            $subject = $namespace === ''
                ? 'the global namespace'
                : "the namespace {$namespace}";
            $errors[] = AreaError::atLine(
                "{$subject} lies in no area: neither at the root nor in a layer of a module that phpstan.dist.neon lists.",
                $line,
            );
        }

        return $errors;
    }

    /**
     * the namespaces that the file declares, by the line of each,
     * and the global namespace for a file that declares none
     *
     * @return array<int, string>
     */
    private static function namespaces(FileNode $file): array
    {
        $namespaces = [];

        foreach ($file->getNodes() as $statement) {
            if ($statement instanceof Namespace_) {
                $namespaces[$statement->getStartLine()]
                    = $statement->name?->toString() ?? '';
            }
        }

        return $namespaces === [] ? [1 => ''] : $namespaces;
    }
}
