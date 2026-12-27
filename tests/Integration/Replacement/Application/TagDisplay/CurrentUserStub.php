<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Replacement\Application\TagDisplay;

use Polunich\Zminna\Replacement\Application\TagDisplay\CurrentUser;

final class CurrentUserStub implements CurrentUser
{
    public bool $canEditPosts = true;

    public function canEditPosts(): bool
    {
        return $this->canEditPosts;
    }
}
