<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tools\PublicApi;

use PhpParser\Node;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\TraitUse;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Reflection\ClassConstantReflection;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ExtendedMethodReflection;
use PHPStan\Reflection\Php\PhpPropertyReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\FileTypeMapper;
use PHPStan\Type\Type;
use Polunich\Zminna\Tools\PresentTypes;
use Polunich\Zminna\Tools\SourceDirectory;

/**
 * a class of `source/` with `@api` names,
 * in its declaration and in the types of the members that are public API,
 * no class of `source/` without `@api`,
 * so that no public part leads its user to a part that is not public.
 * a member is public API by the rule that PHPStan has for its own code:
 * a public member without `@internal`, but a constructor only with `@api`
 *
 * @implements Rule<InClassNode>
 */
final readonly class ClosedSurfaceRule implements Rule
{
    public function __construct(
        private SourceDirectory $sourceDirectory,
        private MarkerReader $markerReader,
        private ReflectionProvider $reflectionProvider,
        private FileTypeMapper $fileTypeMapper,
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
        $file = $scope->getFile();
        $class = $node->getClassReflection();

        if (
            !$this->sourceDirectory->holds($file)
            || $class->isAnonymous()
            || !$this->isApi($class, $file)
        ) {
            return [];
        }

        $classLike = $node->getOriginalNode();
        $name = $class->getName();

        $errors = [];

        foreach ($this->closedNames(
            $this->declarationNames($class, $classLike, $file),
        ) as $closedName) {
            $errors[] = RuleErrorBuilder::message(sprintf(
                '%s %s carries @api and names %s in its declaration; each class of source/ that it names must carry @api.',
                strtolower($class->getClassTypeDescription()),
                $name,
                $closedName,
            ))
                ->identifier('zminna.publicApi.closedSurface')
                ->line($classLike->getStartLine())
                ->build();
        }

        foreach (Member::allOf($classLike) as $member) {
            if (!$this->isPublicApi($member, $file, $name)) {
                continue;
            }

            $names = $this->memberNames($class, $member);

            foreach ($this->closedNames($names) as $closedName) {
                $errors[] = RuleErrorBuilder::message(sprintf(
                    '%s::%s is public API and names %s; each class of source/ that it names must carry @api.',
                    $name,
                    $member->label(),
                    $closedName,
                ))
                    ->identifier('zminna.publicApi.closedSurface')
                    ->line($member->node->getStartLine())
                    ->build();
            }
        }

        return $errors;
    }

    /**
     * whether the class, declared in the file, carries `@api` alone
     */
    private function isApi(ClassReflection $class, string $file): bool
    {
        $docComment = $class->getNativeReflection()->getDocComment();

        return $this->markerReader->markers(
            $docComment === false ? null : $docComment,
            $file,
            $class->getName(),
            null,
        ) === [Marker::Api];
    }

    /**
     * whether the member of a class with `@api` is public API
     */
    private function isPublicApi(
        Member $member,
        string $file,
        string $className,
    ): bool {
        if (!$member->isPublic) {
            return false;
        }

        $markers = $this->markerReader->markers(
            $member->docComment(),
            $file,
            $className,
            $member->methodName(),
        );

        if (in_array(Marker::Internal, $markers, true)) {
            return false;
        }

        if (
            $member->kind === MemberKind::Method
            && strtolower($member->name) === '__construct'
        ) {
            return in_array(Marker::Api, $markers, true);
        }

        return true;
    }

    /**
     * the classes that the declaration of the class names:
     * its parent, its interfaces and its traits,
     * and the types that `@extends`, `@implements` and `@use`
     * give their templates
     *
     * @return list<string>
     */
    private function declarationNames(
        ClassReflection $class,
        ClassLike $classLike,
        string $file,
    ): array {
        $ancestors = [
            ...array_values($class->getImmediateInterfaces()),
            ...array_values($class->getTraits()),
        ];
        $parent = $class->getParentClass();

        if ($parent !== null) {
            $ancestors[] = $parent;
        }

        $names = [];

        foreach ($ancestors as $ancestor) {
            $names[] = $ancestor->getName();
            $templates = $ancestor->getActiveTemplateTypeMap()->getTypes();

            foreach ($templates as $type) {
                array_push($names, ...$type->getReferencedClasses());
            }
        }

        foreach ($classLike->stmts as $statement) {
            $docComment = $statement->getDocComment();

            if (!$statement instanceof TraitUse || $docComment === null) {
                continue;
            }

            $phpDoc = $this->fileTypeMapper->getResolvedPhpDoc(
                $file,
                $class->getName(),
                null,
                null,
                $docComment->getText(),
            );

            foreach ($phpDoc->getUsesTags() as $tag) {
                array_push(
                    $names,
                    ...$tag->getType()->getReferencedClasses(),
                );
            }
        }

        return $names;
    }

    /**
     * the classes that the native and docblock types of the member name
     *
     * @return list<string>
     */
    private function memberNames(ClassReflection $class, Member $member): array
    {
        $types = match ($member->kind) {
            MemberKind::Method => self::methodTypes(
                $class->getNativeMethod($member->name),
            ),
            MemberKind::Property => self::propertyTypes(
                $class->getNativeProperty($member->name),
            ),
            MemberKind::Constant => self::constantTypes(
                $class->getConstant($member->name),
            ),
            MemberKind::EnumCase => [],
        };
        $names = [];

        foreach ($types as $type) {
            array_push($names, ...$type->getReferencedClasses());
        }

        return $names;
    }

    /**
     * the types of the parameters, the return value,
     * the templates and the exceptions of the method
     *
     * @return list<Type>
     */
    private static function methodTypes(ExtendedMethodReflection $method): array
    {
        $types = [];

        foreach ($method->getVariants() as $variant) {
            $types[] = $variant->getNativeReturnType();
            $types[] = $variant->getPhpDocReturnType();

            foreach ($variant->getParameters() as $parameter) {
                $types[] = $parameter->getNativeType();
                $types[] = $parameter->getPhpDocType();
                $types[] = $parameter->getOutType();
            }

            array_push(
                $types,
                ...array_values($variant->getTemplateTypeMap()->getTypes()),
            );
        }

        $types[] = $method->getThrowType();

        return PresentTypes::of($types);
    }

    /**
     * @return list<Type>
     */
    private static function propertyTypes(
        PhpPropertyReflection $property,
    ): array {
        return [$property->getNativeType(), $property->getPhpDocType()];
    }

    /**
     * @return list<Type>
     */
    private static function constantTypes(
        ClassConstantReflection $constant,
    ): array {
        return PresentTypes::of([
            $constant->getNativeType(),
            $constant->getPhpDocType(),
        ]);
    }

    /**
     * the classes of `source/` without `@api` among the names,
     * each once, in the order of the names
     *
     * @param list<string> $names
     *
     * @return list<string>
     */
    private function closedNames(array $names): array
    {
        $closedNames = [];

        foreach ($names as $name) {
            if (!$this->reflectionProvider->hasClass($name)) {
                continue;
            }

            $class = $this->reflectionProvider->getClass($name);
            $file = $class->getFileName();

            if (
                $this->sourceDirectory->holds($file)
                && !$this->isApi($class, $file)
            ) {
                $closedNames[$class->getName()] = true;
            }
        }

        return array_keys($closedNames);
    }
}
