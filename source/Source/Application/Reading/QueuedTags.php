<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application\Reading;

use Polunich\Zminna\Tag\Domain\Tag;

/**
 * the tags that wait for the next read of their site,
 * each held by the object whose texts carry them:
 * an object that nothing else holds any more leaves by itself,
 * so that its tags are neither found nor read
 *
 * @internal
 */
final class QueuedTags
{
    /**
     * by the object, its site and the function that finds its tags
     *
     * @var \WeakMap<object, array{int, \Closure(object): list<Tag>}>
     */
    private \WeakMap $waiting;

    public function __construct()
    {
        $this->waiting = new \WeakMap();
    }

    /**
     * @param list<object> $objects
     * @param \Closure(object): list<Tag> $tagsOf gives the tags of an object;
     *        it must hold none of the objects,
     *        or the queue would keep them alive
     */
    public function add(int $siteId, array $objects, \Closure $tagsOf): void
    {
        foreach ($objects as $object) {
            $this->waiting[$object] = [$siteId, $tagsOf];
        }
    }

    /**
     * the tags of the objects of the site that are still held,
     * in the order of the objects, which wait no longer
     *
     * @return list<Tag>
     */
    public function take(int $siteId): array
    {
        $taken = [];

        foreach ($this->waiting as $object => [$waitingSiteId, $tagsOf]) {
            if ($waitingSiteId === $siteId) {
                $taken[] = [$object, $tagsOf];
            }
        }

        $tags = [];

        foreach ($taken as [$object, $tagsOf]) {
            unset($this->waiting[$object]);
            array_push($tags, ...$tagsOf($object));
        }

        return $tags;
    }
}
