<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Application;

/**
 * the titles of the posts that a filter of titles names by their IDs
 *
 * @internal
 */
interface PostTitles
{
    /**
     * the title of the post of the ID as WordPress renders the post,
     * which in a preview is the title of its autosave,
     * or null when no post has the ID
     */
    public function titleOf(int $id): ?string;
}
