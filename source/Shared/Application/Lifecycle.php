<?php

declare(strict_types=1);

namespace Polunich\Zminna\Shared\Application;

/**
 * how far WordPress has loaded the request
 *
 * @internal
 */
interface Lifecycle
{
    /**
     * whether the action `init` has fired and ended:
     * plugins and the theme add their callbacks up to its end,
     * also in a callback of `init` itself
     */
    public function hasCompletedInit(): bool;
}
