<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tools\Names\Reader;

use PHPStan\PhpDoc\ResolvedPhpDocBlock;
use PHPStan\PhpDoc\Tag\MethodTag;
use PHPStan\PhpDoc\Tag\TemplateTag;
use PHPStan\Type\Type;
use Polunich\Zminna\Tools\PresentTypes;

/**
 * the types that the tags of a docblock hold, as PHPStan resolves them
 */
final class DocblockTypes
{
    /**
     * @return list<Type>
     */
    public static function of(ResolvedPhpDocBlock $phpDoc): array
    {
        $types = [
            ...self::typesOfTypedTags($phpDoc),
            ...self::typesOfTemplates($phpDoc->getTemplateTags()),
        ];

        foreach ($phpDoc->getAssertTags() as $tag) {
            $types[] = $tag->getOriginalType();
        }

        foreach ($phpDoc->getPropertyTags() as $tag) {
            $types[] = $tag->getReadableType();
            $types[] = $tag->getWritableType();
        }

        foreach ($phpDoc->getMethodTags() as $tag) {
            array_push($types, ...self::typesOfMethod($tag));
        }

        return PresentTypes::of($types);
    }

    /**
     * the types of the tags that hold one type each
     *
     * @return list<Type>
     */
    private static function typesOfTypedTags(ResolvedPhpDocBlock $phpDoc): array
    {
        $tags = [
            ...array_values($phpDoc->getVarTags()),
            ...array_values($phpDoc->getParamTags()),
            ...array_values($phpDoc->getParamOutTags()),
            ...array_values($phpDoc->getParamClosureThisTags()),
            ...array_values($phpDoc->getExtendsTags()),
            ...array_values($phpDoc->getImplementsTags()),
            ...array_values($phpDoc->getUsesTags()),
            ...array_values($phpDoc->getMixinTags()),
            ...array_values($phpDoc->getRequireExtendsTags()),
            ...array_values($phpDoc->getRequireImplementsTags()),
            ...array_values($phpDoc->getSealedTags()),
            ...array_filter([
                $phpDoc->getReturnTag(),
                $phpDoc->getThrowsTag(),
                $phpDoc->getSelfOutTag(),
            ]),
        ];
        $types = [];

        foreach ($tags as $tag) {
            $types[] = $tag->getType();
        }

        return $types;
    }

    /**
     * the types of a method tag: of its return value, its templates,
     * its parameters and their default values
     *
     * @return list<Type>
     */
    private static function typesOfMethod(MethodTag $tag): array
    {
        $types = [
            $tag->getReturnType(),
            ...self::typesOfTemplates($tag->getTemplateTags()),
        ];

        foreach ($tag->getParameters() as $parameter) {
            $types[] = $parameter->getType();
            $types[] = $parameter->getDefaultValue();
        }

        return PresentTypes::of($types);
    }

    /**
     * the bounds and the defaults of the templates
     *
     * @param array<TemplateTag> $templates
     *
     * @return list<Type>
     */
    private static function typesOfTemplates(array $templates): array
    {
        $types = [];

        foreach ($templates as $template) {
            $types[] = $template->getBound();
            $types[] = $template->getDefault();
        }

        return PresentTypes::of($types);
    }
}
