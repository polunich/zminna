<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Source\Application\DependentObject;

use Polunich\Zminna\Source\Application\DependentObject\DirectDependents;
use Polunich\Zminna\Source\Domain\Object\ObjectType;
use Polunich\Zminna\Source\Domain\Object\PostChange;

/**
 * finds the attachments and the comments in lists
 */
final readonly class DirectDependentsFake implements DirectDependents
{
    /**
     * @param array<int, list<int>> $attachmentIds by the ID of their parent
     * @param array<int, list<int>> $commentIds by the ID of their post
     */
    public function __construct(
        private array $attachmentIds,
        private array $commentIds = [],
    ) {}

    public function ids(PostChange $change): iterable
    {
        $postIds = array_flip($change->postIds);

        yield ObjectType::Post => array_merge(
            ...array_values(
                array_intersect_key($this->attachmentIds, $postIds),
            ),
        );
        yield ObjectType::Comment => array_merge(
            ...array_values(
                array_intersect_key($this->commentIds, $postIds),
            ),
        );
    }
}
