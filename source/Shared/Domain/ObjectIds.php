<?php

declare(strict_types=1);

namespace Polunich\Zminna\Shared\Domain;

/**
 * reads the IDs of objects of WordPress from values of any type:
 * it and its plugins give an ID as an integer or as the string of one
 *
 * @internal
 */
final class ObjectIds
{
    /**
     * the ID of an object, an integer above 0, or null for anything else.
     * the string of such an integer counts too,
     * as `_validate_cache_id()` of WordPress accepts it
     * and as the rows of a database query hold it
     */
    public static function idFrom(mixed $value): ?int
    {
        if (is_string($value) && (string) (int) $value === $value) {
            $value = (int) $value;
        }

        return is_int($value) && $value > 0 ? $value : null;
    }

    /**
     * the IDs among the values, without what `idFrom()` takes for none
     *
     * @param mixed $values an ID or an array of them
     *
     * @return list<int>
     */
    public static function idsFrom(mixed $values): array
    {
        $ids = array_map(
            self::idFrom(...),
            is_array($values) ? array_values($values) : [$values],
        );

        return array_values(array_filter(
            $ids,
            static fn(?int $id): bool => $id !== null,
        ));
    }
}
