<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Infrastructure;

use Polunich\Zminna\Source\Application\ValueChange\CurrentUser;

/**
 * @internal
 */
final readonly class WordPressCurrentUser implements CurrentUser
{
    public function canAnnounceChanges(): bool
    {
        return current_user_can('zminna_announce_changes');
    }
}
