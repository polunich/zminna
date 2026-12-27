<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Infrastructure;

use Polunich\Zminna\Replacement\Application\PostTitles;

/**
 * reads the titles through `get_post()`
 *
 * @internal
 */
final readonly class WordPressPostTitles implements PostTitles
{
    /**
     * the title of the global post when it has the ID,
     * since in a preview it holds the fields of the autosave,
     * else that of the post as stored.
     * the ID 0 names no post, though `get_post()` takes it for the global one
     */
    public function titleOf(int $id): ?string
    {
        if ($id <= 0) {
            return null;
        }

        $global = get_post();
        $post = $global instanceof \WP_Post && $global->ID === $id
            ? $global
            : get_post($id);

        return $post instanceof \WP_Post ? $post->post_title : null;
    }
}
