<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Presentation\RestApi;

use Polunich\WpJsonApi\Access\EndpointAttempt;
use Polunich\WpJsonApi\Access\EndpointPermission;
use Polunich\Zminna\Replacement\Application\TagDisplay\CurrentUser;

/**
 * lets through a user who can edit the posts of a registered post type
 *
 * @internal
 */
final readonly class EditPostsPermission implements EndpointPermission
{
    public function __construct(private CurrentUser $currentUser) {}

    public function allows(EndpointAttempt $attempt): bool
    {
        return $this->currentUser->canEditPosts();
    }
}
