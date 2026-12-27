<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Infrastructure\TagDisplay;

use Polunich\Zminna\Replacement\Application\TagDisplay\CurrentUser;

/**
 * reads the capabilities of the user from WordPress
 *
 * @internal
 */
final readonly class WordPressCurrentUser implements CurrentUser
{
    /**
     * by the capability that the type declares, as the REST API of WordPress
     * checks it before it answers in the context `edit`:
     * `edit_posts` of posts, `edit_pages` of pages,
     * `edit_theme_options` of templates,
     * or the capability of a type of a plugin
     */
    public function canEditPosts(): bool
    {
        $capabilities = [];

        foreach (get_post_types([], 'objects') as $type) {
            $capability = $type->cap->edit_posts ?? null;

            if (is_string($capability)) {
                $capabilities[$capability] = true;
            }
        }

        foreach (array_keys($capabilities) as $capability) {
            if (current_user_can($capability)) {
                return true;
            }
        }

        return false;
    }
}
