<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tools\Requirements;

/**
 * the core extensions of PHP 8.3, which none of its builds can leave out.
 * the PHP manual lists them among the extensions by membership,
 * with those that a later PHP takes into its core
 */
final class CoreExtensions
{
    /**
     * the directories of their files in the stubs of PhpStorm.
     * `Core` holds the functions of the engine, such as those of classes
     * and errors, and `standard` those of arrays, strings, files and math
     */
    private const NAMES = [
        'Core',
        'standard',
        'date',
        'hash',
        'json',
        'pcre',
        'random',
        'Reflection',
        'SPL',
    ];

    public static function holds(string $extension): bool
    {
        return in_array($extension, self::NAMES, true);
    }
}
