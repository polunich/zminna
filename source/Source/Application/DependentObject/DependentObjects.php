<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application\DependentObject;

use Polunich\Zminna\Source\Application\ObjectChange\ObjectReadException;
use Polunich\Zminna\Source\Domain\Object\ObjectType;
use Polunich\Zminna\Source\Domain\Object\PostChange;

/**
 * the objects of which a visitor sees more or less after a change of posts,
 * such as the comments of a post that is withdrawn and of its attachments
 *
 * @internal
 */
final readonly class DependentObjects
{
    /**
     * the types of the objects that may depend on a post:
     * its attachments, its comments and its author
     */
    public const TYPES = [
        ObjectType::Post,
        ObjectType::Comment,
        ObjectType::User,
    ];

    public function __construct(private DirectDependents $directDependents) {}

    /**
     * the IDs of the objects that depend on the change, under their type.
     * they may be read while they are gone through.
     * an attachment that takes another status
     * changes what a visitor sees of its own comments and attachments,
     * so each level of attachments is a change of posts in its turn,
     * and gives each type once more.
     * each attachment counts once, since it may be its own ancestor:
     * WordPress looks for a loop of parents when it updates a post,
     * not when it attaches media through SQL
     *
     * @return iterable<ObjectType, iterable<int>>
     *
     * @throws ObjectReadException also while the IDs are gone through
     */
    public function ids(PostChange $change): iterable
    {
        $reachedIds = array_fill_keys($change->postIds, true);

        while ($change->postIds !== []) {
            $attachmentIds = [];

            foreach ($this->directDependents->ids($change) as $type => $ids) {
                if ($type !== ObjectType::Post) {
                    yield $type => $ids;

                    continue;
                }

                foreach ($ids as $id) {
                    if (!isset($reachedIds[$id])) {
                        $reachedIds[$id] = true;
                        $attachmentIds[] = $id;
                    }
                }

                yield $type => $attachmentIds;
            }

            $change = PostChange::ofInheritedStatus($attachmentIds);
        }
    }
}
