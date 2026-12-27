<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application\DependentObject;

use Polunich\Zminna\Source\Application\ObjectChange\ObjectReadException;
use Polunich\Zminna\Source\Domain\Object\PostChange;

/**
 * the posts of the current site as the database holds them,
 * also while the cache of WordPress may hold them as they were
 *
 * @internal
 */
interface StoredPosts
{
    /**
     * the fields of the post that a `PostChange` compares, by name,
     * or null when no post has the ID
     *
     * @return non-empty-array<value-of<PostChange::FIELDS>, mixed>|null
     *
     * @throws ObjectReadException
     */
    public function fields(int $id): ?array;
}
