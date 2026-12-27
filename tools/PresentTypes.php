<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tools;

use PHPStan\Type\Type;

/**
 * the types of a declaration, without the `null`
 * that stands for each one that it leaves out
 */
final class PresentTypes
{
    /**
     * @param list<Type|null> $types
     *
     * @return list<Type>
     */
    public static function of(array $types): array
    {
        return array_values(array_filter(
            $types,
            static fn(?Type $type): bool => $type !== null,
        ));
    }
}
