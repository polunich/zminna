<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application\SuspendedInvalidation;

use Polunich\Zminna\Shared\Application\ObjectReadException;

/**
 * the IDs of the posts, of every status, by what they share
 *
 * @internal
 */
interface PostIds
{
    /**
     * the IDs of the children of the post that are of its type:
     * WordPress gives them the parent of the post as it deletes the post.
     * none for a post of a type without hierarchy
     *
     * @return list<int>
     *
     * @throws ObjectReadException
     */
    public function childrenOf(int $postId): array;

    /**
     * the IDs of the posts of the user, of every type
     *
     * @return list<int>
     *
     * @throws ObjectReadException
     */
    public function ofAuthor(int $userId): array;

    /**
     * whether a post of any type has the user as its author
     *
     * @throws ObjectReadException
     */
    public function hasAnyOfAuthor(int $userId): bool;
}
