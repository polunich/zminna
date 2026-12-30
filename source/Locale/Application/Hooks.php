<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Application;

use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Domain\SiteLocale;

/**
 * the hooks of the locales, through which plugins and themes
 * change the locale of the page and the locales of the site
 *
 * @internal
 */
interface Hooks
{
    /**
     * what the filter `zminna_page_locale` returns
     * for the locale found for the page
     */
    public function pageLocale(Locale $locale): mixed;

    /**
     * what the filter `zminna_locales` returns
     * for the locales found for the current site
     *
     * @param list<SiteLocale> $locales
     */
    public function locales(array $locales): mixed;
}
