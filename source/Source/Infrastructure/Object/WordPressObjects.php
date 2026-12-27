<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Infrastructure\Object;

use Polunich\Zminna\Source\Domain\Object\ObjectType;
use Polunich\Zminna\Source\Domain\Object\PostChange;

/**
 * the objects of one type, as WordPress keeps them,
 * and what a built-in source reads of them by default:
 * what WordPress shows a visitor who is not logged in,
 * as its REST API shows it in the context `view`.
 * the decision rests on the object and the name, never on the visitor,
 * so that a cache of pages keyed by their address stays right
 *
 * @internal
 *
 * @template O of object
 */
abstract readonly class WordPressObjects
{
    abstract public function type(): ObjectType;

    /**
     * the label of the built-in source of the type,
     * in the language of the request
     */
    abstract public function label(): string;

    /**
     * the names of the sensitive fields and meta keys, which no tag reads,
     * whatever a site decides
     *
     * @return list<string>
     */
    abstract public function sensitiveNames(): array;

    /**
     * loads the objects that the object cache does not hold yet,
     * and their meta, with one query for each
     *
     * @param non-empty-list<int> $ids
     */
    abstract public function prime(array $ids): void;

    /**
     * the object of the ID,
     * or null when WordPress returns no object of the type for it
     *
     * @return O|null
     */
    abstract public function object(int $id): ?object;

    /**
     * the IDs of the objects that a visitor who is not logged in sees,
     * as keys. it loads what it needs with one query for each kind of data
     *
     * @param array<int, O> $objects by ID
     *
     * @return array<int, true>
     */
    abstract public function publicIds(array $objects): array;

    /**
     * the IDs of the objects of the type
     * for which the change of the posts may change the answer of `publicIds()`,
     * each once. they may be read while they are gone through
     *
     * @return iterable<int>
     */
    public function dependentIds(PostChange $change): iterable
    {
        return [];
    }

    /**
     * the fields of the object as stored, by name:
     * the public properties that its class declares but `filter`,
     * which names the context of an object and is not stored.
     * they are read without the magic methods that WordPress gives its classes
     *
     * @param O $object
     *
     * @return array<string, mixed>
     */
    public function fields(object $object): array
    {
        $values = get_object_vars($object);
        $fields = [];

        foreach (array_keys(get_class_vars($object::class)) as $name) {
            if (
                is_string($name)
                && $name !== 'filter'
                && array_key_exists($name, $values)
            ) {
                $fields[$name] = $values[$name];
            }
        }

        return $fields;
    }

    /**
     * whether the REST API shows the field of a public object
     * to a visitor who is not logged in
     *
     * @param O $object
     */
    final public function showsField(object $object, string $name): bool
    {
        return in_array($name, $this->publicFields($object), true);
    }

    /**
     * whether the REST API gives a visitor who is not logged in
     * the stored value of the meta key of a public object,
     * as a field of its own or among the registered meta
     *
     * @param O $object
     */
    final public function showsMeta(object $object, string $key): bool
    {
        return in_array($key, $this->publicMetaKeys($object), true)
            || $this->showsRegisteredMeta($object, $key);
    }

    /**
     * the names of the fields of the object that the REST API shows
     *
     * @param O $object
     *
     * @return list<string>
     */
    abstract protected function publicFields(object $object): array;

    /**
     * the meta keys of the object whose stored values the REST API shows
     * as fields of their own, though no one registers the keys for it
     *
     * @param O $object
     *
     * @return list<string>
     */
    protected function publicMetaKeys(object $object): array
    {
        return [];
    }

    /**
     * the subtype of the object that WordPress registers meta keys for;
     * the type itself for a type without subtypes
     *
     * @param O $object
     */
    protected function subtype(object $object): string
    {
        return $this->type()->value;
    }

    /**
     * whether the REST API shows the registered meta of the object
     *
     * @param O $object
     */
    protected function hasRegisteredMeta(object $object): bool
    {
        return true;
    }

    /**
     * whether the meta key is registered to show in the REST API,
     * for every object of the type or for the subtype of the object,
     * and the REST API gives a visitor the value as it is stored
     *
     * @param O $object
     */
    private function showsRegisteredMeta(object $object, string $key): bool
    {
        if (!$this->hasRegisteredMeta($object)) {
            return false;
        }

        $type = $this->type()->value;
        $keys = [
            ...get_registered_meta_keys($type),
            ...get_registered_meta_keys($type, $this->subtype($object)),
        ];
        $arguments = $keys[$key] ?? null;
        $shown = is_array($arguments)
            ? $arguments['show_in_rest'] ?? false
            : false;

        return is_array($shown)
            ? self::showsStoredValue($shown)
            : (bool) $shown;
    }

    /**
     * whether the REST API gives the stored value of a meta key
     * in the context `view`: its schema may keep the key for other contexts,
     * and its `prepare_callback` may hide a part of the value
     *
     * @param array<mixed> $shown the array under `show_in_rest`
     */
    private static function showsStoredValue(array $shown): bool
    {
        if ($shown === [] || (bool) ($shown['prepare_callback'] ?? false)) {
            return false;
        }

        $schema = $shown['schema'] ?? null;
        $contexts = is_array($schema) ? $schema['context'] ?? null : null;

        return !is_array($contexts) || in_array('view', $contexts, true);
    }
}
