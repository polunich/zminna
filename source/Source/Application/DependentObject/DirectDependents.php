<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application\DependentObject;

use Polunich\Zminna\Source\Application\ObjectChange\ObjectReadException;
use Polunich\Zminna\Source\Domain\Object\ObjectType;
use Polunich\Zminna\Source\Domain\Object\PostChange;

/**
 * the objects whose visibility a post itself decides,
 * such as its comments, its author and its attachments
 *
 * @internal
 */
interface DirectDependents
{
    /**
     * the IDs of the objects whose visibility the change of the posts changes,
     * under their type, each type once.
     * a post may have any number of comments,
     * so the IDs may be read while they are gone through.
     * what depends on these objects in its turn is not among them
     *
     * @return iterable<ObjectType, iterable<int>>
     *
     * @throws ObjectReadException also while the IDs are gone through
     */
    public function ids(PostChange $change): iterable;
}
