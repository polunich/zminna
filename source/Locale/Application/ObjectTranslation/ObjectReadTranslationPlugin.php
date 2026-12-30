<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Application\ObjectTranslation;

use Polunich\Zminna\Locale\Application\TranslationPlugin\TranslationPlugin;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Shared\Domain\ObjectType;

/**
 * a translation plugin that translates an object of WordPress
 * while WordPress reads it, to the locale of the request
 *
 * @internal
 */
interface ObjectReadTranslationPlugin extends TranslationPlugin
{
    /**
     * runs the read and gives what it returns.
     * meanwhile the plugin translates objects of the type
     * to the given locale or not at all, never to that of the request;
     * one that it does not translate is read as WordPress stores it.
     * after the read, also one that throws, the plugin is as it was
     *
     * @template T
     *
     * @param \Closure(): T $read
     *
     * @return T
     */
    public function readIn(
        Locale $locale,
        ObjectType $type,
        \Closure $read,
    ): mixed;
}
