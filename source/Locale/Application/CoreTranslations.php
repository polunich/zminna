<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Application;

use Polunich\Zminna\Locale\Domain\Code;

/**
 * the translations of WordPress itself: the locales that it has them in,
 * the one that it shows, and the switch to another.
 * each locale is named by its code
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
    public function determinedLocaleCode(): Code;

    /**
     * the locale of the translations that WordPress gives at the moment,
     * set when it last loaded or switched them.
     * reading it applies no filter, unlike `determinedLocaleCode()`
     */
    public function translationLocaleCode(): Code;

    /**
     * the locale that the settings of the site name, `get_locale()`,
     * or the one that `switch_to_locale()` put in its place meanwhile
     */
    public function configuredLocaleCode(): Code;

    /**
     * the locales that WordPress may switch to:
     * `en_US` and those of the installed language packs
     *
     * @return list<Code>
     */
    public function installedLocaleCodes(): array;

    /**
     * switches the translations of WordPress, `$wp_locale` among them,
     * to the locale, as `switch_to_locale()` does;
     * whether it switched, which it does not for the current locale
     * or one that is not installed
     */
    public function switchLocale(Code $code): bool;

    /**
     * restores the locale before the last switch that `switchLocale()` made
     */
    public function restoreLocale(): void;
}
