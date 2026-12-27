<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Application\TagDisplay;

/**
 * the user of the request, as far as they see the tags as written
 *
 * @internal
 */
interface CurrentUser
{
    /**
     * whether the user can edit the posts of a registered post type,
     * by the capability that the type declares
     */
    public function canEditPosts(): bool;
}
