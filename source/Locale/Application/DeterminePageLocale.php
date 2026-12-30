<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Application;

use Polunich\Zminna\Locale\Application\Report\WrongUse;
use Polunich\Zminna\Locale\Application\Report\WrongUseReports;
use Polunich\Zminna\Locale\Application\TranslationPlugin\Plugins;
use Polunich\Zminna\Locale\Domain\IdentifierStandard;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Domain\PageLocale;
use Polunich\Zminna\Locale\Domain\SiteLocale;
use Polunich\Zminna\Shared\Application\RecursionGuard;
use Polunich\Zminna\Shared\Application\Sites;
use Polunich\Zminna\Shared\Domain\MessageValue;

/**
 * determines the locale that the values of the current request show in:
 * the one that the active translation plugin gives,
 * or the one that WordPress translates the request in
 * where the plugin leaves the locale to WordPress;
 * then the filter `zminna_page_locale`, through which a site decides last.
 * each call determines it anew, since a translation plugin may choose it
 * after the first values of the request are read.
 *
 * a locale that the plugin takes from a header of the request
 * counts only where the site that serves the request has it:
 * the sender of a request writes its headers,
 * and so chooses among the locales of the site at most.
 * a page has one locale, also for the values of another site of a network
 *
 * @internal
 */
final class DeterminePageLocale
{
    private bool $hasReportedWrongLocale = false;

    private readonly RecursionGuard $recursionGuard;

    public function __construct(
        private readonly Plugins $plugins,
        private readonly SiteLocales $siteLocales,
        private readonly CoreLocale $coreLocale,
        private readonly Hooks $hooks,
        private readonly WrongUseReports $wrongUseReports,
        private readonly Sites $sites,
    ) {
        $this->recursionGuard = new RecursionGuard();
    }

    /**
     * a result of the filter that names no locale
     * is reported once in a request, and the locale found before it stays;
     * a callback of the filter that shows a value gets that one as well.
     * a call asks WordPress for its locale once,
     * since WordPress runs the callbacks of its filters each time
     */
    public function __invoke(): PageLocale
    {
        $pluginLocale = $this->pluginLocale();
        $corePageLocale = $this->coreLocale->current();
        $found = $pluginLocale === null
            ? $corePageLocale
            : $corePageLocale->withLocale($pluginLocale);
        $foundLocale = $found->locale();
        $filtered = $this->recursionGuard->call(
            'filter',
            fn(): mixed => $this->hooks->pageLocale($foundLocale),
            static fn(): Locale => $foundLocale,
        );

        $locale = self::localeOf($filtered);

        if ($locale !== null) {
            return $corePageLocale->withLocale($locale);
        }

        if (!$this->hasReportedWrongLocale) {
            $this->hasReportedWrongLocale = true;
            $this->wrongUseReports->report(
                __METHOD__,
                WrongUse::InvalidPageLocale,
                is_string($filtered)
                    ? json_encode($filtered, MessageValue::FLAGS)
                    : get_debug_type($filtered),
            );
        }

        return $found;
    }

    /**
     * the locale that a result of the filter names,
     * or null for a result that names none
     */
    private static function localeOf(mixed $filtered): ?Locale
    {
        if ($filtered instanceof Locale) {
            return $filtered;
        }

        if ($filtered instanceof SiteLocale) {
            return $filtered->locale();
        }

        return Locale::tryFromIdentifier(
            $filtered,
            IdentifierStandard::WordPress,
        );
    }

    /**
     * the locale that the active plugin gives, or null where it gives none.
     * code that shows a value while the plugin answers,
     * or while the locales of the site are read for its answer,
     * gets none either: the value shows in the locale of WordPress
     */
    private function pluginLocale(): ?Locale
    {
        return $this->recursionGuard->call(
            'plugin',
            $this->trustedPluginLocale(...),
            static fn(): null => null,
        );
    }

    /**
     * the locale of the active plugin;
     * null for one from a header of the request
     * that is no locale of the site that serves it
     */
    private function trustedPluginLocale(): ?Locale
    {
        $locale = $this->plugins->pageLocale();

        if (
            $locale !== null
            && $this->plugins->takesLocaleFromHeader()
            && !$this->isOfTheServingSite($locale)
        ) {
            return null;
        }

        return $locale;
    }

    private function isOfTheServingSite(Locale $locale): bool
    {
        return $this->sites->within(
            $this->sites->servingId(),
            fn(): bool => $this->siteLocales->find($locale) !== null,
        );
    }
}
