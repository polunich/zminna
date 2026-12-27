<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tools\PublicApi;

/**
 * a tag of a docblock that says whether an element is public API
 */
enum Marker: string
{
    /**
     * the element belongs to the public API of the package,
     * the meaning that phpDocumentor gives `@api`
     */
    case Api = '@api';

    /**
     * the element lies outside the promise of backward compatibility,
     * the meaning that Symfony gives `@internal`
     */
    case Internal = '@internal';

    /**
     * the markers as a message lists them, or "no marker" for none
     *
     * @param list<self> $markers
     */
    public static function listed(array $markers): string
    {
        if ($markers === []) {
            return 'no marker';
        }

        return implode(
            ' and ',
            array_map(
                static fn(self $marker): string => $marker->value,
                $markers,
            ),
        );
    }
}
