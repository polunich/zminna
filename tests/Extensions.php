<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests;

use Polunich\Zminna\Shared\Application\ExtensionCalls;
use Polunich\Zminna\Shared\Infrastructure\WordPressCurrentHooks;

/**
 * what the tests share of the code of plugins and themes
 */
final class Extensions
{
    /**
     * the calls to such code for an answer,
     * over the stack of the hooks of WordPress
     */
    public static function calls(): ExtensionCalls
    {
        return new ExtensionCalls(new WordPressCurrentHooks());
    }
}
