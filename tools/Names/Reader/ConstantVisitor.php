<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tools\Names\Reader;

use PHPStan\PhpDocParser\Ast\AbstractNodeVisitor;
use PHPStan\PhpDocParser\Ast\ConstExpr\ConstFetchNode;
use PHPStan\PhpDocParser\Ast\Node;
use PHPStan\PhpDocParser\Ast\NodeTraverser;
use PHPStan\PhpDocParser\Ast\PhpDoc\Doctrine\DoctrineTagValueNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\MethodTagValueNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\TemplateTagValueNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\TypeAliasImportTagValueNode;
use PHPStan\PhpDocParser\Ast\Type\ArrayShapeItemNode;
use PHPStan\PhpDocParser\Ast\Type\CallableTypeNode;
use PHPStan\PhpDocParser\Ast\Type\IdentifierTypeNode;
use PHPStan\PhpDocParser\Ast\Type\ObjectShapeItemNode;

/**
 * collects the names of a docblock that may be global constants:
 * those that stand as a type and those of its expressions.
 * the arguments of a Doctrine annotation, the keys of shapes,
 * the class that a type alias is imported from
 * and the templates of a method tag or a callable type are none
 */
final class ConstantVisitor extends AbstractNodeVisitor
{
    /**
     * @var list<string>
     */
    private array $typeNames = [];

    /**
     * @var list<string>
     */
    private array $expressionNames = [];

    /**
     * the keys of shapes and the classes that a type alias is imported from:
     * names that are no type
     *
     * @var array<int, true>
     */
    private array $nonTypes = [];

    /**
     * the templates of each method tag and callable type
     * that the node stands in, which resolve before a constant
     *
     * @var list<list<string>>
     */
    private array $templates = [];

    public function enterNode(Node $node): ?int
    {
        if ($node instanceof DoctrineTagValueNode) {
            return NodeTraverser::DONT_TRAVERSE_CHILDREN;
        }

        $nonType = self::nonTypeOf($node);

        if ($nonType !== null) {
            $this->nonTypes[spl_object_id($nonType)] = true;
        }

        if (
            $node instanceof MethodTagValueNode
            || $node instanceof CallableTypeNode
        ) {
            $this->templates[] = array_values(array_map(
                static fn(TemplateTagValueNode $template): string
                    => $template->name,
                $node->templateTypes,
            ));
        }

        if ($node instanceof IdentifierTypeNode && $this->isType($node)) {
            $this->typeNames[] = $node->name;
        }

        if ($node instanceof ConstFetchNode && $node->className === '') {
            $this->expressionNames[] = $node->name;
        }

        return null;
    }

    public function leaveNode(Node $node): null
    {
        if (
            $node instanceof MethodTagValueNode
            || $node instanceof CallableTypeNode
        ) {
            array_pop($this->templates);
        }

        return null;
    }

    /**
     * the names that stand as a type
     *
     * @return list<string>
     */
    public function typeNames(): array
    {
        return $this->typeNames;
    }

    /**
     * the names that stand in an expression, as a default value
     *
     * @return list<string>
     */
    public function expressionNames(): array
    {
        return $this->expressionNames;
    }

    /**
     * the child of the node that is a name and no type, if any
     */
    private static function nonTypeOf(Node $node): ?Node
    {
        return match (true) {
            $node instanceof ArrayShapeItemNode,
            $node instanceof ObjectShapeItemNode => $node->keyName,
            $node instanceof TypeAliasImportTagValueNode
                => $node->importedFrom,
            default => null,
        };
    }

    /**
     * whether the name stands as a type
     * and is not that of a template declared around it
     */
    private function isType(IdentifierTypeNode $node): bool
    {
        return !isset($this->nonTypes[spl_object_id($node)])
            && !in_array($node->name, array_merge(...$this->templates), true);
    }
}
