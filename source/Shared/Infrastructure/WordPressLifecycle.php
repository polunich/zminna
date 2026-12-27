<?php

declare(strict_types=1);

namespace Polunich\Zminna\Shared\Infrastructure;

use Polunich\Zminna\Shared\Application\Lifecycle;

/**
 * asks WordPress which actions it has fired and which one it is firing:
 * it counts an action from its first callback on
 *
 * @internal
 */
final readonly class WordPressLifecycle implements Lifecycle
{
    public function hasCompletedInit(): bool
    {
        return did_action('init') > 0 && !doing_action('init');
    }
}
