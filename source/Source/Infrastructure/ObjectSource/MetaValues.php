<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Infrastructure\ObjectSource;

use Polunich\Zminna\Source\Infrastructure\Object\WordPressObjects;

/**
 * the meta of the objects, by the argument `meta`
 *
 * @internal
 *
 * @template O of object
 *
 * @implements ObjectValues<O>
 */
final readonly class MetaValues implements ObjectValues
{
    /**
     * @param WordPressObjects<O> $objects
     */
    public function __construct(private WordPressObjects $objects) {}

    public function argument(): string
    {
        return 'meta';
    }

    public function label(): string
    {
        return __('meta key', 'zminna');
    }

    public function isPublic(object $object, string $name): bool
    {
        return $this->objects->showsMeta($object, $name);
    }

    /**
     * the first value of the meta key, a registered default included
     */
    public function value(object $object, int $id, string $name): mixed
    {
        // `add_metadata()` stores no key that PHP reads as false,
        // and `get_metadata()` takes such a key for a request for all the meta
        if ($name === '0') {
            return null;
        }

        $values = get_metadata($this->objects->type()->value, $id, $name);

        return is_array($values) && $values !== []
            ? reset($values)
            : null;
    }
}
