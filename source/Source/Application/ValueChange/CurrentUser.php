<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application\ValueChange;

/**
 * the user of the request, as far as they announce changes of values
 *
 * @internal
 */
interface CurrentUser
{
    /**
     * whether the user holds the capability `zminna_announce_changes`,
     * which no role holds by default
     */
    public function canAnnounceChanges(): bool;
}
