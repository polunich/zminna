<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tools\PublicApi;

use PhpParser\Node;
use PhpParser\Node\Stmt\ClassLike;

/**
 * a member that a class-like declares itself:
 * a method, a property, a constant or an enumeration case,
 * with the node that holds its docblock
 */
final readonly class Member
{
    private function __construct(
        public MemberKind $kind,
        public string $name,
        public Node $node,
        public bool $isPublic,
    ) {}

    /**
     * the members that the class-like declares, in the order it declares them,
     * a constructor followed by the properties that it promotes
     *
     * @return list<self>
     */
    public static function allOf(ClassLike $classLike): array
    {
        $members = [];

        foreach ($classLike->stmts as $statement) {
            if ($statement instanceof Node\Stmt\ClassMethod) {
                $members[] = new self(
                    MemberKind::Method,
                    $statement->name->toString(),
                    $statement,
                    $statement->isPublic(),
                );

                foreach ($statement->params as $parameter) {
                    if ($parameter->flags !== 0) {
                        $members[] = new self(
                            MemberKind::Property,
                            self::variableName($parameter),
                            $parameter,
                            $parameter->isPublic(),
                        );
                    }
                }
            } elseif ($statement instanceof Node\Stmt\Property) {
                foreach ($statement->props as $property) {
                    $members[] = new self(
                        MemberKind::Property,
                        $property->name->toString(),
                        $statement,
                        $statement->isPublic(),
                    );
                }
            } elseif ($statement instanceof Node\Stmt\ClassConst) {
                foreach ($statement->consts as $constant) {
                    $members[] = new self(
                        MemberKind::Constant,
                        $constant->name->toString(),
                        $statement,
                        $statement->isPublic(),
                    );
                }
            } elseif ($statement instanceof Node\Stmt\EnumCase) {
                $members[] = new self(
                    MemberKind::EnumCase,
                    $statement->name->toString(),
                    $statement,
                    true,
                );
            }
        }

        return $members;
    }

    /**
     * the member as PHP writes it after `::`: `name()`, `$name` or `NAME`
     */
    public function label(): string
    {
        return match ($this->kind) {
            MemberKind::Method => $this->name . '()',
            MemberKind::Property => '$' . $this->name,
            MemberKind::Constant, MemberKind::EnumCase => $this->name,
        };
    }

    public function docComment(): ?string
    {
        return $this->node->getDocComment()?->getText();
    }

    /**
     * the method in whose scope the docblock of the member is read,
     * or null for a member that is no method
     */
    public function methodName(): ?string
    {
        return $this->kind === MemberKind::Method ? $this->name : null;
    }

    private static function variableName(Node\Param $parameter): string
    {
        $variable = $parameter->var;

        if (
            !$variable instanceof Node\Expr\Variable
            || !is_string($variable->name)
        ) {
            throw new \LogicException(
                'the name of a promoted property is not plain; it must be that of a variable, as $name.',
            );
        }

        return $variable->name;
    }
}
