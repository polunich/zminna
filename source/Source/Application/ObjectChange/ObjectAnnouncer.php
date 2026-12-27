<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application\ObjectChange;

use Polunich\Zminna\Source\Application\Report\Failure;
use Polunich\Zminna\Source\Application\Report\FailureReports;
use Polunich\Zminna\Source\Application\Report\Notification;
use Polunich\Zminna\Source\Application\ValueChange\AnnounceChange;
use Polunich\Zminna\Source\Domain\Lookup\ArgumentSet;
use Polunich\Zminna\Source\Domain\Object\ObjectType;
use Polunich\Zminna\Tag\Domain\Grammar;

/**
 * announces the changes of the built-in sources
 * by the objects of WordPress that changed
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
        private FailureReports $failureReports,
    ) {
        $this->grammar = new Grammar();
    }

    /**
     * announces every value of the objects,
     * those of many objects through several announcements
     *
     * @param iterable<int> $ids
     */
    public function announceObjects(ObjectType $type, iterable $ids): void
    {
        $argumentSets = [];

        foreach ($ids as $id) {
            $argumentSets[] = new ArgumentSet(['id' => (string) $id]);

            if (count($argumentSets) === self::MAX_OBJECT_COUNT) {
                $this->announce($type, $argumentSets);
                $argumentSets = [];
            }
        }

        $this->announce($type, $argumentSets);
    }

    /**
     * announces the values of the meta keys, each of its object.
     * a key that no tag can give is left out
     *
     * @param list<array{int, string}> $keysOfObjects the ID of the object
     *        and the key
     */
    public function announceMeta(ObjectType $type, array $keysOfObjects): void
    {
        $argumentSets = [];

        foreach ($keysOfObjects as [$objectId, $key]) {
            if ($this->grammar->acceptsValue($key)) {
                $argumentSets[] = new ArgumentSet([
                    'meta' => $key,
                    'id' => (string) $objectId,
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
