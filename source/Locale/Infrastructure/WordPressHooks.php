<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Infrastructure;

use Polunich\Zminna\Locale\Application\Hooks;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Domain\SiteLocale;

/**
 * applies the filters of the locales
 *
 * @internal
 */
final readonly class WordPressHooks implements Hooks
{
    public function pageLocale(Locale $locale): mixed
    {
        /**
         * filters the locale that the values of tags show in,
         * once at each read of tags for the current request:
         * sources read in it, and formatters format for it.
         * a translation plugin that translates pages
         * without the locale of WordPress returns the locale of the page.
         * a callback returns a locale, one of the locales of the site
         * or a locale code, such as `de_DE`. its code alone counts:
         * whether WordPress loaded it for the request is read from WordPress
         *
         * @param Locale $locale the locale that
         *        the active translation plugin gives,
         *        or the one of `determine_locale()`
         */
        return apply_filters('zminna_page_locale', $locale);
    }

    public function locales(array $locales): mixed
    {
        /**
         * filters the locales that the site shows its pages in,
         * once in a request: a preview of a tag takes one of them,
         * and an author picks it from them
         *
         * @param list<SiteLocale> $locales those that
         *        the active translation plugin gives,
         *        or the locale of the site
         *        and those of the installed core translations
         */
        return apply_filters('zminna_locales', $locales);
    }
}
