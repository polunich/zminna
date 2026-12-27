<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Application\TranslationPlugin;

use Polunich\Zminna\Locale\Domain\Code;
use Polunich\Zminna\Locale\Domain\SiteLocale;

/**
 * a plugin that shows the site in several locales, asked through its own API:
 * the locale of the current request, where WordPress does not carry it,
 * and the locales that the plugin shows the site in
 *
 * @internal
 */
interface TranslationPlugin
{
    public function isActive(): bool;

    /**
     * the code of the locale that the plugin shows the current request in,
     * or null where it leaves the locale to WordPress,
     * as a plugin that sets the locale of WordPress does
     */
    public function pageLocaleCode(): ?Code;

    /**
     * the locales that the plugin shows the site in,
     * or null where it offers no list of them
     *
     * @return list<SiteLocale>|null
     */
    public function locales(): ?array;
}
