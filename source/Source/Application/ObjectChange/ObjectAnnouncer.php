<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application\ObjectChange;

use Polunich\Zminna\Locale\Application\ObjectTranslation\ObjectTranslations;
use Polunich\Zminna\Shared\Application\ObjectReadException;
use Polunich\Zminna\Shared\Domain\ObjectType;
use Polunich\Zminna\Source\Application\Report\Failure;
use Polunich\Zminna\Source\Application\Report\FailureReports;
use Polunich\Zminna\Source\Application\Report\Notification;
use Polunich\Zminna\Source\Application\ValueChange\AnnounceChange;
use Polunich\Zminna\Source\Domain\Lookup\ArgumentSet;
use Polunich\Zminna\Tag\Domain\Grammar;

/**
 * announces the changes of the built-in sources
 * by the objects of WordPress that changed.
 * a tag that names an object may show its translation, another object,
 * so a change of one is announced for all that translate each other
 *
 * @internal
 */
final readonly class ObjectAnnouncer
{
    /**
     * the most objects that one announcement names,
     * since a post may have any number of comments.
     * the argument sets of as many take about half a megabyte of memory,
     * and fewer would fire the action more often and save little of it
     */
    private const MAX_OBJECT_COUNT = 1000;

    private Grammar $grammar;

    public function __construct(
        private AnnounceChange $announceChange,
        private ObjectTranslations $objectTranslations,
        private FailureReports $failureReports,
    ) {
        $this->grammar = new Grammar();
    }

    /**
     * announces every value of the objects and of their translations,
     * those of many objects through several announcements,
     * and every value of the source of the type
     * where a read of the translations fails
     *
     * @param iterable<int> $ids
     */
    public function announceObjects(ObjectType $type, iterable $ids): void
    {
        foreach (self::chunks($ids) as $chunk) {
            $groupMemberIds = $this->groupMemberIds($type, $chunk);

            if ($groupMemberIds === null) {
                return;
            }

            $this->announceEveryValue(
                $type,
                array_values(array_unique(array_merge(...$groupMemberIds))),
            );
        }
    }

    /**
     * announces the values of the meta keys, each of its object
     * and of the translations of the object,
     * and every value of the source of the type
     * where the read of the translations fails.
     * a key that no tag can give is left out
     *
     * @param list<array{int, string}> $keysOfObjects the ID of the object
     *        and the key
     */
    public function announceMeta(ObjectType $type, array $keysOfObjects): void
    {
        $keysOfObjects = array_values(array_filter(
            $keysOfObjects,
            fn(array $keyOfObject): bool
                => $this->grammar->acceptsValue($keyOfObject[1]),
        ));
        $groupMemberIds = $this->groupMemberIds(
            $type,
            array_values(array_unique(array_column($keysOfObjects, 0))),
        );

        if ($groupMemberIds === null) {
            return;
        }

        $argumentSets = [];

        foreach ($keysOfObjects as [$objectId, $key]) {
            foreach ($groupMemberIds[$objectId] as $id) {
                $argumentSets[] = new ArgumentSet([
                    'meta' => $key,
                    'id' => (string) $id,
                ]);
            }
        }

        $this->announce($type, $argumentSets);
    }

    /**
     * announces every value of the source of the type
     */
    public function announceEveryObject(ObjectType $type): void
    {
        $this->announce($type, null);
    }

    /**
     * announces every value of the sources of the types
     * in place of the objects that a failed read did not give,
     * and reports the failure
     */
    public function announceUnreadObjects(
        ObjectReadException $exception,
        ObjectType ...$types,
    ): void {
        $this->failureReports->reportOnce(
            __METHOD__,
            Failure::DatabaseFailed,
            $exception->getMessage(),
        );

        foreach ($types as $type) {
            $this->announceEveryObject($type);
        }
    }

    /**
     * the IDs in parts of at most as many as one announcement names;
     * the last part may be empty
     *
     * @param iterable<int> $ids
     *
     * @return \Generator<list<int>>
     */
    private static function chunks(iterable $ids): \Generator
    {
        $chunk = [];

        foreach ($ids as $id) {
            $chunk[] = $id;

            if (count($chunk) === self::MAX_OBJECT_COUNT) {
                yield $chunk;

                $chunk = [];
            }
        }

        yield $chunk;
    }

    /**
     * the objects and those that translate each of them,
     * or null where their read failed,
     * which is announced as a change of every object
     *
     * @param list<int> $ids
     *
     * @return array<int, list<int>>|null
     */
    private function groupMemberIds(ObjectType $type, array $ids): ?array
    {
        try {
            return $this->objectTranslations->groupMemberIds($type, $ids);
        } catch (ObjectReadException $exception) {
            $this->announceUnreadObjects($exception, $type);

            return null;
        }
    }

    /**
     * @param list<int> $ids
     */
    private function announceEveryValue(ObjectType $type, array $ids): void
    {
        $argumentSets = array_map(
            static fn(int $id): ArgumentSet
                => new ArgumentSet(['id' => (string) $id]),
            $ids,
        );

        foreach (array_chunk($argumentSets, self::MAX_OBJECT_COUNT) as $chunk) {
            $this->announce($type, $chunk);
        }
    }

    /**
     * announces the argument sets, or every value of the source for null.
     * the names of the built-in sources and the argument sets
     * that this class builds are right,
     * so the notification of the change stays empty
     *
     * @param list<ArgumentSet>|null $argumentSets
     */
    private function announce(ObjectType $type, ?array $argumentSets): void
    {
        ($this->announceChange)(
            $type->value,
            $argumentSets,
            new Notification(),
        );
    }
}
