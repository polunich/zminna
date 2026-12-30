<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Application;

use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Domain\PageLocale;
use Polunich\Zminna\Shared\Application\RecursionGuard;

/**
 * the locale of WordPress: the one that it translates the request in,
 * the one whose translations it gives at the moment,
 * and the switch to another.
 * the installed core translations are read once in a request,
 * as the locale switcher of WordPress reads them
 *
 * @internal
 */
final class CoreLocale
{
    /**
     * @var list<Locale>|null
     */
    private ?array $installedLocales = null;

    private readonly RecursionGuard $recursionGuard;

    public function __construct(
        private readonly CoreTranslations $coreTranslations,
    ) {
        $this->recursionGuard = new RecursionGuard();
    }

    /**
     * the locale of the request, as WordPress determines it.
     * it counts as one that WordPress loaded
     * only where its core translation is installed:
     * without that, `$wp_locale` and `wp_date()` give the data of English
     */
    public function current(): PageLocale
    {
        $locale = $this->locale();

        return new PageLocale($locale, $this->holds($locale));
    }

    /**
     * the locale whose translations WordPress gives at the moment,
     * and in which its numbers and its dates show.
     * reading it runs no callback of a filter, unlike `current()`
     */
    public function translationLocale(): Locale
    {
        return $this->coreTranslations->translationLocale();
    }

    /**
     * switches WordPress to the core translation that serves the locale;
     * whether it switched (see `CoreTranslations::switchLocale()`)
     */
    public function switchTo(Locale $locale): bool
    {
        return $this->coreTranslations->switchLocale($locale);
    }

    /**
     * restores the locale before the last switch that `switchTo()` made
     */
    public function restore(): void
    {
        $this->coreTranslations->restoreLocale();
    }

    /**
     * the locale that WordPress translates the request in.
     * code that shows a value while WordPress determines it,
     * as a callback of the filter `locale`,
     * gets the locale of the translations that WordPress gives meanwhile
     */
    private function locale(): Locale
    {
        return $this->recursionGuard->call(
            'WordPress',
            $this->coreTranslations->determinedLocale(...),
            $this->coreTranslations->translationLocale(...),
        );
    }

    /**
     * whether WordPress holds the core translation of the locale
     */
    private function holds(Locale $locale): bool
    {
        $this->installedLocales
            ??= $this->coreTranslations->installedLocales();

        foreach ($this->installedLocales as $installed) {
            if ($installed->equals($locale)) {
                return true;
            }
        }

        return false;
    }
}
