<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests;

use PHPUnit\Framework\Assert;

/**
 * the limit of backtracking of the engine of regular expressions of PHP,
 * `pcre.backtrack_limit`, which a test sets for the length of a call
 */
final class BacktrackLimit
{
    private const SETTING = 'pcre.backtrack_limit';

    /**
     * what the call returns under a limit of no step,
     * at which the engine gives up a search that tries a match,
     * as it does at its limit in a long text
     *
     * @template T
     *
     * @param \Closure(): T $call
     *
     * @return T
     */
    public static function exhaustedIn(\Closure $call): mixed
    {
        return self::restoredAfter(static function () use ($call): mixed {
            self::exhaust();

            return $call();
        });
    }

    /**
     * what the call returns, with the limit after it as before it,
     * for a call that runs `exhaust()` itself at some point:
     * the engine runs the searches before that point
     * and gives up those after it
     *
     * @template T
     *
     * @param \Closure(): T $call
     *
     * @return T
     */
    public static function restoredAfter(\Closure $call): mixed
    {
        $limit = ini_get(self::SETTING);
        Assert::assertIsString($limit);

        try {
            return $call();
        } finally {
            ini_set(self::SETTING, $limit);
        }
    }

    public static function exhaust(): void
    {
        ini_set(self::SETTING, '0');
    }
}
