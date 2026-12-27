<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Application\TranslationPlugin;

/**
 * a translation plugin that takes the locale of the page
 * from a header of the request
 *
 * @internal
 */
interface HeaderTranslationPlugin extends TranslationPlugin
{
    /**
     * the name of the header
     */
    public function localeHeader(): string;
}
