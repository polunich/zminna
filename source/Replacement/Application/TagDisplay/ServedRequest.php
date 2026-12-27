<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Application\TagDisplay;

/**
 * the request that WordPress serves: whom it shows the text to
 *
 * @internal
 */
interface ServedRequest
{
    /**
     * whether WordPress serves the request for the admin,
     * which shows the tags as written
     */
    public function isForTheAdmin(): bool;
}
