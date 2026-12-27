<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Infrastructure;

use Polunich\Zminna\Replacement\Application\Edit\EditedPostTypes;

/**
 * reads the post types from WordPress
 *
 * @internal
 */
final readonly class WordPressEditedPostTypes implements EditedPostTypes
{
    /**
     * by a screen of the admin for the type, or by the REST API,
     * which a type must be in for the block editor to edit it
     */
    public function contain(string $postType): bool
    {
        $type = get_post_type_object($postType);

        return $type !== null && ($type->show_ui || $type->show_in_rest);
    }
}
