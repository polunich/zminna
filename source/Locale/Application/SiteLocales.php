<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Application;

use Polunich\Zminna\Locale\Application\Report\WrongUse;
use Polunich\Zminna\Locale\Application\Report\WrongUseReports;
use Polunich\Zminna\Locale\Application\TranslationPlugin\Plugins;
use Polunich\Zminna\Locale\Domain\Code;
use Polunich\Zminna\Locale\Domain\SiteLocale;
use Polunich\Zminna\Shared\Application\RecursionGuard;

/**
 * the locales that the site shows its pages in, read once in a request:
 * those that the active translation plugin gives,
 * otherwise the locale of the site, `en_US`
 * and those of the installed core translations,
 * which WordPress translates.
 * the filter `zminna_locales` decides last: through it a site
 * adds and removes locales, and says which of them WordPress translates.
 * a caller checks first that the action `init` has ended
 *
 * @internal
 */
final class SiteLocales
{
    /**
     * the locales as the filter leaves them,
     * or null before the first read ends
     *
     * @var list<SiteLocale>|null
     */
    private ?array $locales = null;

    private readonly RecursionGuard $recursionGuard;

    public function __construct(
        private readonly Plugins $plugins,
        private readonly CoreTranslations $coreTranslations,
        private readonly Hooks $hooks,
        private readonly WrongUseReports $wrongUseReports,
    ) {
        $this->recursionGuard = new RecursionGuard();
    }

    /**
     * the locales, each code once.
     * a callback of the filter that asks for them gets those found,
     * so that the filter runs once
     *
     * @return list<SiteLocale>
     */
    public function all(): array
    {
        return $this->locales ?? $this->recursionGuard->call(
            'filter',
            $this->read(...),
            $this->found(...),
        );
    }

    /**
     * the locale of the code, or null where the site has none
     */
    public function find(Code $code): ?SiteLocale
    {
        foreach ($this->all() as $locale) {
            if ($locale->code() === $code->text()) {
                return $locale;
            }
        }

        return null;
    }

    /**
     * the locales, kept once the filter ends without an exception
     *
     * @return list<SiteLocale>
     */
    private function read(): array
    {
        $this->locales = $this->filtered($this->found());

        return $this->locales;
    }

    /**
     * the locales of the active plugin;
     * where no plugin gives a list, those of WordPress.
     * the first entry of each code
     *
     * @return list<SiteLocale>
     */
    private function found(): array
    {
        $locales = $this->plugins->locales() ?? array_map(
            static fn(Code $code): SiteLocale => new SiteLocale(
                $code->text(),
                isTranslatedByWordPress: true,
            ),
            [
                $this->coreTranslations->configuredLocaleCode(),
                ...$this->coreTranslations->installedLocaleCodes(),
            ],
        );
        $byCode = [];

        foreach ($locales as $locale) {
            $byCode[$locale->code()] ??= $locale;
        }

        return array_values($byCode);
    }

    /**
     * the locales that the filter returns for those found,
     * each code once. an entry of another kind or of a code
     * that an entry before it holds is left out,
     * and a result that is no array leaves those found
     *
     * @param list<SiteLocale> $found
     *
     * @return list<SiteLocale>
     */
    private function filtered(array $found): array
    {
        $functionName = __CLASS__ . '::all';
        $given = $this->hooks->locales($found);

        if (!is_array($given)) {
            $this->wrongUseReports->report(
                $functionName,
                WrongUse::NonArrayLocales,
                get_debug_type($given),
            );

            return $found;
        }

        $locales = [];

        foreach ($given as $locale) {
            if (!$locale instanceof SiteLocale) {
                $this->wrongUseReports->report(
                    $functionName,
                    WrongUse::InvalidLocalesEntry,
                    get_debug_type($locale),
                );
            } elseif (isset($locales[$locale->code()])) {
                $this->wrongUseReports->report(
                    $functionName,
                    WrongUse::RepeatedLocalesEntry,
                    $locale->code(),
                );
            } else {
                $locales[$locale->code()] = $locale;
            }
        }

        return array_values($locales);
    }
}
