<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tools\Names\Reader;

use PhpParser\Comment\Doc;
use PhpParser\Node;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use PHPStan\Analyser\NameScope;
use PHPStan\Analyser\Scope;
use PHPStan\Node\FileNode;
use PHPStan\PhpDoc\ResolvedPhpDocBlock;
use PHPStan\PhpDocParser\Ast\NodeTraverser;
use PHPStan\Type\FileTypeMapper;
use PHPStan\Type\Type;
use Polunich\Zminna\Tools\Names\Declarations;
use Polunich\Zminna\Tools\Names\NameKind;
use Polunich\Zminna\Tools\Names\Reference;

/**
 * reads the names that code uses:
 * in the code of a file, the names of its `use` statements
 * and the names that PHP resolves;
 * in a docblock, the classes of its types
 * and of the class constants of its expressions,
 * and its global constants, as PHPStan resolves them
 */
final readonly class Reader
{
    public function __construct(
        private FileTypeMapper $fileTypeMapper,
        private Declarations $declarations,
    ) {}

    /**
     * the names in the code of the file, without its docblocks
     *
     * @return list<Reference>
     */
    public function referencesInCode(FileNode $file): array
    {
        $references = [];

        foreach ($file->getNodes() as $statement) {
            [$namespace, $nodes] = $statement instanceof Stmt\Namespace_
                ? [$statement->name?->toString() ?? '', $statement->stmts]
                : ['', [$statement]];
            array_push($references, ...$this->referencesIn($nodes, $namespace));
        }

        return $references;
    }

    /**
     * the classes and the global constants that the docblock names,
     * read in the scope of the node that it stands on.
     * the classes of types come from the tags that PHPStan resolves,
     * which leave out a tag that a tag with the prefix `phpstan-` overrides;
     * the classes of class constants and the global constants
     * come from every tag that holds a type,
     * so that the overridden tag counts as well
     *
     * @return list<Reference>
     */
    public function referencesInDocblock(Doc $docComment, Scope $scope): array
    {
        $phpDoc = $this->phpDocIn($scope, $docComment->getText());
        $references = [];

        foreach ([
            [NameKind::ClassLike, $this->classesOf($phpDoc, $scope)],
            [NameKind::Constant, $this->constantsOf($phpDoc, $scope)],
        ] as [$kind, $names]) {
            foreach ($names as $name) {
                $references[] = new Reference(
                    $kind,
                    $name,
                    $scope->getNamespace() ?? '',
                    $docComment->getStartLine(),
                );
            }
        }

        return $references;
    }

    /**
     * the names that the nodes use, in the order of the code.
     * the name of a called function or of a constant
     * counts as a function or a constant, never as a class
     *
     * @param array<Node> $nodes
     *
     * @return list<Reference>
     */
    private function referencesIn(array $nodes, string $namespace): array
    {
        $references = [];
        $functionAndConstantNames = [];
        $allNodes = (new NodeFinder())->find(
            $nodes,
            static fn(Node $node): bool => true,
        );

        foreach ($allNodes as $node) {
            if ($node instanceof Stmt\Use_ || $node instanceof Stmt\GroupUse) {
                array_push($references, ...self::imports($node, $namespace));
            } elseif (
                $node instanceof FuncCall
                && $node->name instanceof Name
            ) {
                $functionAndConstantNames[spl_object_id($node->name)] = true;
                $references[] = $this->fallbackReference(
                    NameKind::Function,
                    $node->name,
                    $namespace,
                );
            } elseif ($node instanceof ConstFetch) {
                $functionAndConstantNames[spl_object_id($node->name)] = true;
                $references[] = $this->fallbackReference(
                    NameKind::Constant,
                    $node->name,
                    $namespace,
                );
            } elseif (
                $node instanceof FullyQualified
                && !isset($functionAndConstantNames[spl_object_id($node)])
            ) {
                $references[] = new Reference(
                    NameKind::ClassLike,
                    $node->toString(),
                    $namespace,
                    $node->getStartLine(),
                );
            }
        }

        return $references;
    }

    /**
     * @return list<Reference>
     */
    private static function imports(
        Stmt\Use_|Stmt\GroupUse $statement,
        string $namespace,
    ): array {
        $prefix = $statement instanceof Stmt\GroupUse
            ? $statement->prefix->toString() . '\\'
            : '';
        $references = [];

        foreach ($statement->uses as $use) {
            $references[] = new Reference(
                self::importedKind($statement->type | $use->type),
                $prefix . $use->name->toString(),
                $namespace,
                $use->getStartLine(),
            );
        }

        return $references;
    }

    private static function importedKind(int $useType): NameKind
    {
        return match ($useType) {
            Stmt\Use_::TYPE_FUNCTION => NameKind::Function,
            Stmt\Use_::TYPE_CONSTANT => NameKind::Constant,
            default => NameKind::ClassLike,
        };
    }

    /**
     * the function or the constant that the name resolves to:
     * an unqualified name is the name in the namespace of the code
     * where one is declared there, and the global name otherwise,
     * as PHP falls back for these and for no other name
     */
    private function fallbackReference(
        NameKind $kind,
        Name $name,
        string $namespace,
    ): Reference {
        $resolved = $name->toString();
        $namespaced = $name->getAttribute('namespacedName');

        if (
            !$name instanceof FullyQualified
            && $namespaced instanceof FullyQualified
            && $this->declarations->hold($kind, $namespaced->toString())
        ) {
            $resolved = $namespaced->toString();
        }

        return new Reference(
            $kind,
            $resolved,
            $namespace,
            $name->getStartLine(),
        );
    }

    /**
     * the docblock read in the class, the trait and the function
     * of the scope, as the rules of PHPStan read one
     */
    private function phpDocIn(
        Scope $scope,
        string $docComment,
    ): ResolvedPhpDocBlock {
        return $this->fileTypeMapper->getResolvedPhpDoc(
            $scope->getFile(),
            $scope->getClassReflection()?->getName(),
            $scope->getTraitReflection()?->getName(),
            $scope->getFunction()?->getName(),
            $docComment,
        );
    }

    /**
     * the classes in the types of the tags of the docblock.
     * PHPStan resolves a class constant to its value, which keeps no class,
     * so the class of each is read by its name, as a type alias is:
     * as the type of a docblock in the same scope
     *
     * @return list<string>
     */
    private function classesOf(ResolvedPhpDocBlock $phpDoc, Scope $scope): array
    {
        $types = DocblockTypes::of($phpDoc);
        $writtenTypes = [
            ...array_keys($phpDoc->getTypeAliasTags()),
            ...self::constantClasses($phpDoc),
        ];

        foreach ($writtenTypes as $type) {
            $types[] = $this->typeIn($scope, $type);
        }

        $names = [];

        foreach ($types as $type) {
            array_push($names, ...$type->getReferencedClasses());
        }

        foreach ($phpDoc->getTypeAliasImportTags() as $tag) {
            $names[] = $tag->getImportedFrom();
        }

        return array_values(array_unique($names));
    }

    /**
     * the classes of the class constants that the docblock names,
     * as it writes them: `Foo` of `Foo::BAR` and of `Foo::BAR_*`
     *
     * @return list<string>
     */
    private static function constantClasses(ResolvedPhpDocBlock $phpDoc): array
    {
        $visitor = new ClassConstantVisitor();
        (new NodeTraverser([$visitor]))->traverse($phpDoc->getPhpDocNodes());

        return $visitor->classNames();
    }

    /**
     * the global constants that the docblock names.
     * PHPStan keeps the type of a constant, not its name,
     * so the names come from the docblock itself.
     *
     * a name that stands as a type counts where PHPStan reads it as a constant.
     * `NULL`, `TRUE` and `FALSE` count as the constants that PHP declares.
     *
     * PHPStan does not resolve a constant in the default value of a method tag.
     * such a name counts as code names one:
     * as the first constant that it may resolve to and that is declared,
     * or as written where none is
     *
     * @return list<string>
     */
    private function constantsOf(
        ResolvedPhpDocBlock $phpDoc,
        Scope $scope,
    ): array {
        $nameScope = $phpDoc->getNullableNameScope();

        if ($nameScope === null) {
            return [];
        }

        $visitor = new ConstantVisitor();
        (new NodeTraverser([$visitor]))->traverse($phpDoc->getPhpDocNodes());

        $constants = [];

        foreach ($visitor->typeNames() as $name) {
            $constant = $this->constantOfType($name, $nameScope, $scope);

            if ($constant !== null) {
                $constants[] = $constant;
            }
        }

        foreach ($visitor->expressionNames() as $name) {
            $constants[] = $this->declaredConstant($name, $nameScope)
                ?? ltrim($name, '\\');
        }

        return array_values(array_unique($constants));
    }

    /**
     * the constant that PHPStan reads a name in a type as, if any:
     * for a name in capitals, digits and underscores
     * that is no type alias and no class,
     * the first declared one of its namespace and of the global namespace.
     * a template or a keyword may have the name of a constant as well:
     * then the scope resolves the name to another type than the constant has
     */
    private function constantOfType(
        string $name,
        NameScope $nameScope,
        Scope $scope,
    ): ?string {
        if (
            preg_match('((?:^|\\\\)[A-Z_][A-Z0-9_]*$)', $name) !== 1
            || $nameScope->hasTypeAlias($name)
            || $this->declarations->hold(
                NameKind::ClassLike,
                $nameScope->resolveStringName($name),
            )
        ) {
            return null;
        }

        $constant = $this->declaredConstant($name, $nameScope);

        if (
            $constant === null
            || !$this->typeIn($scope, $name)->equals(
                $this->typeIn($scope, '\\' . $constant),
            )
        ) {
            return null;
        }

        return $constant;
    }

    /**
     * the first declared one of the constants that a name may resolve to,
     * as PHPStan picks one (`NameScope::resolveConstantNames()`)
     */
    private function declaredConstant(
        string $name,
        NameScope $nameScope,
    ): ?string {
        foreach ($nameScope->resolveConstantNames($name) as $constant) {
            if ($this->declarations->hold(NameKind::Constant, $constant)) {
                return $constant;
            }
        }

        return null;
    }

    /**
     * what a docblock in the scope resolves the type to
     */
    private function typeIn(Scope $scope, string $type): Type
    {
        $tags = $this->phpDocIn($scope, '/** @var ' . $type . ' */')
            ->getVarTags();
        $tag = reset($tags);

        if ($tag === false) {
            throw new \LogicException(sprintf(
                'PHPStan resolves no type from @var %s; the tag must hold a type of a docblock.',
                $type,
            ));
        }

        return $tag->getType();
    }
}
