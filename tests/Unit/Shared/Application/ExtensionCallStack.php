<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Shared\Application;

use Polunich\Zminna\Shared\Application\ExtensionCalls;

/**
 * the call stack as a fake source, formatter or translation plugin
 * of a test sees it while it is asked for an answer
 */
final class ExtensionCallStack
{
    /**
     * whether the code that asks runs in a call to an extension
     */
    public static function showsACall(): bool
    {
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $call) {
            if (
                ($call['class'] ?? null) === ExtensionCalls::class
                && $call['function'] === 'make'
            ) {
                return true;
            }
        }

        return false;
    }
}
