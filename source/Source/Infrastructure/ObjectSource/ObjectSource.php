<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Infrastructure\ObjectSource;

use Polunich\Zminna\Locale\Application\ObjectTranslation\ObjectTranslations;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Shared\Application\ObjectReadException;
use Polunich\Zminna\Source\Application\Describable;
use Polunich\Zminna\Source\Application\Report\Failure;
use Polunich\Zminna\Source\Application\Report\FailureReports;
use Polunich\Zminna\Source\Application\Report\WrongUse;
use Polunich\Zminna\Source\Application\Report\WrongUseReports;
use Polunich\Zminna\Source\Application\Source;
use Polunich\Zminna\Source\Domain\Description\Description;
use Polunich\Zminna\Source\Domain\Description\Parameter;
use Polunich\Zminna\Source\Domain\Description\ParameterSet;
use Polunich\Zminna\Source\Domain\Lookup\ArgumentSet;
use Polunich\Zminna\Source\Domain\Lookup\Lookup;
use Polunich\Zminna\Source\Domain\Lookup\Reason;
use Polunich\Zminna\Source\Domain\Lookup\Result;
use Polunich\Zminna\Source\Infrastructure\Object\WordPressObjects;

/**
 * a built-in source: a field or a meta key of an object of one type,
 * read as stored, by the arguments `id` and one of `field` and `meta`.
 * where a translation plugin translates the object by other ones,
 * the ID stands for all of them: the source reads the one of the locale,
 * and the one of the ID where that gives no value.
 * it reads what a visitor who is not logged in sees,
 * unless the filter `zminna_is_object_value_readable` decides otherwise,
 * and never a sensitive value of WordPress
 *
 * @internal
 *
 * @template O of object
 */
final readonly class ObjectSource implements Source, Describable
{
    /**
     * the ID of an object: digits without a leading zero
     */
    private const ID = '/\A[1-9][0-9]*\z/';

    /**
     * the values that a tag names, each kind by an argument of its own
     *
     * @var list<ObjectValues<O>>
     */
    private array $valueKinds;

    /**
     * @param WordPressObjects<O> $objects
     */
    public function __construct(
        private WordPressObjects $objects,
        private ObjectTranslations $objectTranslations,
        private WrongUseReports $wrongUseReports,
        private FailureReports $failureReports,
    ) {
        $this->valueKinds = [
            new FieldValues($objects),
            new MetaValues($objects),
        ];
    }

    public function name(): string
    {
        return $this->objects->type()->value;
    }

    public function requestDataKeys(): array
    {
        return [];
    }

    /**
     * `id` with `field` or with `meta`. neither of the two offers choices:
     * which fields and meta keys a visitor may read
     * depends on the site and on each object
     */
    public function description(): Description
    {
        return new Description(
            $this->objects->label(),
            [
                new Parameter('id', __('ID', 'zminna')),
                ...array_map(
                    static fn(ObjectValues $values): Parameter
                        => new Parameter($values->argument(), $values->label()),
                    $this->valueKinds,
                ),
            ],
            array_map(
                static fn(ObjectValues $values): ParameterSet
                    => new ParameterSet(['id', $values->argument()]),
                $this->valueKinds,
            ),
        );
    }

    public function results(Lookup $lookup): array
    {
        $locale = $lookup->pageLocale()->locale();
        $targets = array_map($this->target(...), $lookup->argumentSets());
        $ids = [];

        foreach ($targets as $target) {
            if ($target !== null && $target['id'] !== null) {
                $ids[$target['id']] = $target['id'];
            }
        }

        $translatedIds = $this->translatedIds($locale, array_values($ids));
        $objects = $this->objects($locale, [...$ids, ...$translatedIds]);
        $publicIds = $this->objects->publicIds($objects);

        return array_map(
            fn(?array $target): Result => $target === null
                ? Result::withoutValue(Reason::ArgumentsInvalid)
                : $this->translatedResult(
                    $target,
                    $translatedIds,
                    $objects,
                    $publicIds,
                    $locale,
                ),
            $targets,
        );
    }

    /**
     * the IDs of the objects that translate those of the IDs to the locale,
     * by the ID that they translate.
     * where the database fails to tell them, the objects of the IDs show,
     * as they do where they have no translation
     *
     * @param list<int> $ids
     *
     * @return array<int, int>
     */
    private function translatedIds(Locale $locale, array $ids): array
    {
        try {
            return $this->objectTranslations
                ->idsIn($locale, $this->objects->type(), $ids);
        } catch (ObjectReadException $exception) {
            $this->failureReports->reportOnce(
                __METHOD__,
                Failure::TranslationsUnread,
                $this->name(),
                $exception->getMessage(),
            );

            return [];
        }
    }

    /**
     * the objects that exist, by their ID,
     * as `ObjectTranslations::readIn()` gives them for the locale
     *
     * @param list<int> $ids
     *
     * @return array<int, O>
     */
    private function objects(Locale $locale, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $this->objects->prime($ids);

        return $this->objectTranslations->readIn(
            $locale,
            $this->objects->type(),
            function () use ($ids): array {
                $objects = [];

                foreach ($ids as $id) {
                    $object = $this->objects->object($id);

                    if ($object !== null) {
                        $objects[$id] = $object;
                    }
                }

                return $objects;
            },
        );
    }

    /**
     * what the arguments ask for, or null
     * unless they are exactly an ID and one of `field` and `meta`
     *
     * @return array{
     *     values: ObjectValues<O>,
     *     id: int|null,
     *     name: string,
     * }|null the ID is null when it is past the largest integer of PHP
     */
    private function target(ArgumentSet $argumentSet): ?array
    {
        $id = $argumentSet->get('id') ?? '';

        if (
            count($argumentSet->toArray()) !== 2
            || preg_match(self::ID, $id) !== 1
        ) {
            return null;
        }

        foreach ($this->valueKinds as $values) {
            $name = $argumentSet->get($values->argument());

            if ($name !== null) {
                $number = (int) $id;

                return [
                    'values' => $values,
                    'id' => (string) $number === $id ? $number : null,
                    'name' => $name,
                ];
            }
        }

        return null;
    }

    /**
     * the value of the translation, or that of the object of the ID
     * where there is no translation or it gives no value:
     * it is not public, or has no such field or meta key
     *
     * @param array{
     *     values: ObjectValues<O>,
     *     id: int|null,
     *     name: string,
     * } $target
     * @param array<int, int> $translatedIds the IDs of the translations,
     *        by the ID of the object that they translate
     * @param array<int, O> $objects the objects of the lookup, by ID
     * @param array<int, true> $publicIds the IDs of the objects
     *        that a visitor who is not logged in sees, as keys
     */
    private function translatedResult(
        array $target,
        array $translatedIds,
        array $objects,
        array $publicIds,
        Locale $locale,
    ): Result {
        $id = $target['id'];
        $translatedId = $id === null ? null : ($translatedIds[$id] ?? null);

        if ($translatedId !== null) {
            $result = $this->result(
                ['id' => $translatedId] + $target,
                $objects,
                $publicIds,
                $locale,
            );

            if ($result->reason() === null) {
                return $result;
            }
        }

        return $this->result($target, $objects, $publicIds, $locale);
    }

    /**
     * the object first, then the decision, then the sensitive names,
     * then the value:
     * a refused name gives `Reason::ValueRefused`
     * whether the object holds it or not
     *
     * @param array{
     *     values: ObjectValues<O>,
     *     id: int|null,
     *     name: string,
     * } $target
     * @param array<int, O> $objects the objects of the lookup, by ID
     * @param array<int, true> $publicIds the IDs of the objects
     *        that a visitor who is not logged in sees, as keys
     */
    private function result(
        array $target,
        array $objects,
        array $publicIds,
        Locale $locale,
    ): Result {
        $id = $target['id'];
        $object = $id === null ? null : ($objects[$id] ?? null);

        if ($id === null || $object === null) {
            return Result::withoutValue(Reason::ObjectNotFound);
        }

        ['values' => $values, 'name' => $name] = $target;
        $isPublic = isset($publicIds[$id])
            && $values->isPublic($object, $name);

        if (
            !$this->isReadable($isPublic, $object, $values->argument(), $name)
            || $this->isSensitive($name)
        ) {
            return Result::withoutValue(Reason::ValueRefused);
        }

        $value = $this->objectTranslations->readIn(
            $locale,
            $this->objects->type(),
            static fn(): mixed => $values->value($object, $id, $name),
        );

        if ($value === null) {
            return Result::withoutValue(Reason::ValueNotFound);
        }

        if (!is_scalar($value)) {
            return Result::withoutValue(Reason::ValueRefused);
        }

        return Result::withValue((string) $value);
    }

    private function isReadable(
        bool $isPublic,
        object $object,
        string $argument,
        string $name,
    ): bool {
        /**
         * filters whether a built-in source reads
         * a field or a meta key of an object.
         * the decision must rest on the object and the name,
         * never on the visitor, or a cache of pages keyed by their address
         * serves the values of one visitor to another.
         * the sensitive values of WordPress stay refused
         * whatever the filter returns
         *
         * @param bool $isReadable whether a visitor
         *        who is not logged in sees the value in WordPress
         * @param string $source the name of the source: `post`, `term`,
         *        `comment` or `user`
         * @param object $object the `WP_Post`, `WP_Term`, `WP_Comment`
         *        or `WP_User` that the value is read from:
         *        the one that the tag names, or its translation
         * @param string $argument the argument of the tag
         *        that names the value: `field` or `meta`
         * @param string $name the name of the field or the meta key
         */
        $isReadable = apply_filters(
            'zminna_is_object_value_readable',
            $isPublic,
            $this->name(),
            $object,
            $argument,
            $name,
        );

        if (is_bool($isReadable)) {
            return $isReadable;
        }

        $this->wrongUseReports->report(
            __METHOD__,
            WrongUse::NonBooleanIsObjectValueReadable,
            get_debug_type($isReadable),
        );

        return false;
    }

    /**
     * whether the name holds a sensitive value of WordPress,
     * whatever the case of its letters
     */
    private function isSensitive(string $name): bool
    {
        return in_array(
            strtolower($name),
            array_map(strtolower(...), $this->objects->sensitiveNames()),
            true,
        );
    }
}
