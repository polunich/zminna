<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Shared\Application;

use Polunich\Zminna\Shared\Application\Lifecycle;

/**
 * tells what a test says of the action `init`: by default that it has ended
 */
final class LifecycleStub implements Lifecycle
{
    public bool $hasCompletedInit = true;

    public function hasCompletedInit(): bool
    {
        return $this->hasCompletedInit;
    }
}
