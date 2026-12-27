<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Application;

use Polunich\Zminna\Locale\Application\Report\WrongUse;
use Polunich\Zminna\Locale\Application\Report\WrongUseReports;
use Polunich\Zminna\Locale\Application\TranslationPlugin\Plugins;
use Polunich\Zminna\Locale\Domain\Code;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Domain\SiteLocale;
use Polunich\Zminna\Shared\Application\RecursionGuard;
use Polunich\Zminna\Shared\Domain\MessageValue;

/**
 * the locale that the values of the current request show in,
 * read anew at each call, since a translation plugin may choose it
 * after the first values of a request are read:
 * the one that the active plugin gives, where WordPress does not carry it,
 * otherwise the one WordPress translates the request in;
 * then the filter `zminna_page_locale`, through which a site decides last.
 * the locale tells whether WordPress loaded it for the request.
 * a locale that the plugin takes from a header of the request counts
 * only where it is a locale of the site: whoever sends the request
 * writes the header, and would choose the locale of the values with it
 *
 * @internal
 */
final class PageLocale
{
    private bool $hasReportedWrongLocale = false;

    private readonly RecursionGuard $recursionGuard;

    public function __construct(
        private readonly Plugins $plugins,
        private readonly SiteLocales $siteLocales,
        private readonly CoreLocale $coreLocale,
        private readonly Hooks $hooks,
        private readonly WrongUseReports $wrongUseReports,
    ) {
        $this->recursionGuard = new RecursionGuard();
    }

    /**
     * the locale; the one before the filter where the filter returns
     * neither a locale nor a locale code, which is reported once in a request.
     * a callback of the filter that shows a value
     * gets the one before the filter as well.
     * a locale that the filter returns counts by its code alone:
     * whether WordPress loaded it for the request is read here.
     * a call asks WordPress for its locale once
     */
    public function __invoke(): Locale
    {
        $pluginCode = $this->pluginLocaleCode();
        $coreLocale = $this->coreLocale->current();
        $found = $pluginCode === null
            ? $coreLocale
            : $pluginCode->localeGiven($coreLocale);
        $filtered = $this->recursionGuard->call(
            'filter',
            fn(): mixed => $this->hooks->pageLocale($found),
            static fn(): Locale => $found,
        );

        if ($filtered === $found) {
            return $found;
        }

        $isLocale = $filtered instanceof Locale
            || $filtered instanceof SiteLocale;
        $code = Code::tryFrom($isLocale ? $filtered->code() : $filtered);

        if ($code !== null) {
            return $code->localeGiven($coreLocale);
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
     * the code that the active plugin gives, or null where it gives none.
     * code that shows a value while the plugin answers,
     * or while the locales of the site are read for its answer,
     * gets none either: the value shows in the locale of WordPress
     */
    private function pluginLocaleCode(): ?Code
    {
        return $this->recursionGuard->call(
            'plugin',
            $this->trustedPluginLocaleCode(...),
            static fn(): null => null,
        );
    }

    /**
     * the code of the active plugin, or null for one
     * from a header of the request that names no locale of the site
     */
    private function trustedPluginLocaleCode(): ?Code
    {
        $code = $this->plugins->pageLocaleCode();

        if (
            $code !== null
            && $this->plugins->takesLocaleFromHeader()
            && $this->siteLocales->find($code) === null
        ) {
            return null;
        }

        return $code;
    }
}
