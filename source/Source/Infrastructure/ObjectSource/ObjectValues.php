<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Infrastructure\ObjectSource;

/**
 * the values of the objects of one type that one argument of a tag names
 *
 * @internal
 *
 * @template O of object
 */
interface ObjectValues
{
    /**
     * the argument of a tag that names a value
     */
    public function argument(): string;

    /**
     * the label of its parameter, in the language of the request
     */
    public function label(): string;

    /**
     * whether a visitor who is not logged in sees the value of the name
     * once the visitor sees the object
     *
     * @param O $object
     */
    public function isPublic(object $object, string $name): bool;

    /**
     * the value of the name as stored, or null where the object holds none
     *
     * @param O $object
     */
    public function value(object $object, int $id, string $name): mixed;
}
