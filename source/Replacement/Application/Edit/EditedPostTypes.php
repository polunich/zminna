<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Application\Edit;

/**
 * the post types whose posts authors edit in the admin.
 * the posts of any other type hold what code keeps for itself
 *
 * @internal
 */
interface EditedPostTypes
{
    public function contain(string $postType): bool;
}
