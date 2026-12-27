<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Infrastructure\ObjectSource;

use Polunich\Zminna\Source\Infrastructure\Object\WordPressObjects;

/**
 * the fields of the objects, by the argument `field`
 *
 * @internal
 *
 * @template O of object
 *
 * @implements ObjectValues<O>
 */
final readonly class FieldValues implements ObjectValues
{
    /**
     * @param WordPressObjects<O> $objects
     */
    public function __construct(private WordPressObjects $objects) {}

    public function argument(): string
    {
        return 'field';
    }

    public function label(): string
    {
        return __('field', 'zminna');
    }

    public function isPublic(object $object, string $name): bool
    {
        return $this->objects->showsField($object, $name);
    }

    public function value(object $object, int $id, string $name): mixed
    {
        return $this->objects->fields($object)[$name] ?? null;
    }
}
