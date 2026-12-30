<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Application;

use Polunich\Zminna\Locale\Domain\Locale;

/**
 * the translations of WordPress itself: the locales that it has them in,
 * the one that it shows, and the switch to another
 *
 * @internal
 */
interface CoreTranslations
{
    /**
     * the locale that WordPress translates the request in at the moment,
     * `determine_locale()`, which a translation plugin
     * and `switch_to_locale()` change while a request runs
     */
    public function determinedLocale(): Locale;

    /**
     * the locale of the translations that WordPress gives at the moment,
     * set when it last loaded or switched them.
     * reading it applies no filter, unlike `determinedLocale()`
     */
    public function translationLocale(): Locale;

    /**
     * the locale that the settings of the current site name:
     * for the site that serves the request `get_locale()`,
     * which `switch_to_locale()` and the filter `locale` change;
     * for another site of a network, the one of its settings alone
     */
    public function configuredLocale(): Locale;

    /**
     * the locales that WordPress may switch to:
     * the one that is built into it
     * and those of the installed language packs
     *
     * @return list<Locale>
     */
    public function installedLocales(): array;

    /**
     * switches the translations of WordPress, `$wp_locale` among them,
     * to the installed ones that serve the locale (see `LocaleMatcher`),
     * as `switch_to_locale()` does;
     * whether it switched, which it does not where they are the current ones
     * or none is installed
     */
    public function switchLocale(Locale $locale): bool;

    /**
     * restores the locale before the last switch that `switchLocale()` made
     */
    public function restoreLocale(): void;
}
