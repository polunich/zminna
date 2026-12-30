<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Application;

use Polunich\Zminna\Locale\Application\Report\WrongUse;
use Polunich\Zminna\Locale\Application\Report\WrongUseReports;
use Polunich\Zminna\Locale\Application\TranslationPlugin\Plugins;
use Polunich\Zminna\Locale\Domain\IdentifierStandard;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Domain\SiteLocale;
use Polunich\Zminna\Shared\Application\RecursionGuard;
use Polunich\Zminna\Shared\Application\Sites;

/**
 * the locales that the current site shows its pages in,
 * read once in a request for each site of a network:
 * those that the active translation plugin gives,
 * otherwise the locale of the site, the one that is built into WordPress
 * and those of the installed core translations,
 * which WordPress translates.
 * the filter `zminna_locales` decides last: through it a site
 * adds and removes locales, and says which of them WordPress translates.
 * WordPress loads the plugins of the site that serves the request alone,
 * so after `switch_to_blog()` they answer for the other site as well.
 * a caller checks first that the action `init` has ended
 *
 * @internal
 */
final class SiteLocales
{
    /**
     * the locales as the filter leaves them, by the ID of the site;
     * a site is missing before its first read ends
     *
     * @var array<int, list<SiteLocale>>
     */
    private array $localesBySite = [];

    private readonly RecursionGuard $recursionGuard;

    public function __construct(
        private readonly Plugins $plugins,
        private readonly CoreTranslations $coreTranslations,
        private readonly Hooks $hooks,
        private readonly WrongUseReports $wrongUseReports,
        private readonly Sites $sites,
    ) {
        $this->recursionGuard = new RecursionGuard();
    }

    /**
     * the locales, each locale once.
     * a callback of the filter that asks for those of the same site
     * gets those found, so that the filter runs once for a site
     *
     * @return list<SiteLocale>
     */
    public function all(): array
    {
        $siteId = $this->sites->currentId();

        return $this->localesBySite[$siteId] ?? $this->recursionGuard->call(
            (string) $siteId,
            fn(): array => $this->read($siteId),
            $this->found(...),
        );
    }

    /**
     * the locale of the site that the value names,
     * or null where it names none.
     * a `Locale` and a `SiteLocale` name the locale that equals them.
     * a text is read as a Unicode locale identifier first.
     * where the site has no such locale,
     * the text names the first locale whose name in WordPress it is,
     * compared letter for letter, as WordPress compares names:
     * `de_DE` names `de-DE-u-nu-latn`, whose name leaves the extension out
     */
    public function find(SiteLocale|Locale|string $named): ?SiteLocale
    {
        if (is_string($named)) {
            return $this->findByText($named);
        }

        return $this->findByLocale(
            $named instanceof SiteLocale ? $named->locale() : $named,
        );
    }

    private function findByLocale(Locale $locale): ?SiteLocale
    {
        foreach ($this->all() as $siteLocale) {
            if ($siteLocale->locale()->equals($locale)) {
                return $siteLocale;
            }
        }

        return null;
    }

    private function findByText(string $text): ?SiteLocale
    {
        $locale = Locale::tryFromIdentifier($text);
        $equal = $locale === null ? null : $this->findByLocale($locale);

        if ($equal !== null) {
            return $equal;
        }

        foreach ($this->all() as $siteLocale) {
            $name = $siteLocale->locale()
                ->identifier(IdentifierStandard::WordPress);

            if ($name === $text) {
                return $siteLocale;
            }
        }

        return null;
    }

    /**
     * reads the locales of the current site and keeps them.
     * an exception of the filter leaves nothing kept,
     * so the next call applies the filter again
     *
     * @param int $siteId the ID of the current site
     *
     * @return list<SiteLocale>
     */
    private function read(int $siteId): array
    {
        $this->localesBySite[$siteId] = $this->filtered($this->found());

        return $this->localesBySite[$siteId];
    }

    /**
     * the locales of the active plugin;
     * where no plugin gives a list, those of WordPress.
     * the first entry of each locale
     *
     * @return list<SiteLocale>
     */
    private function found(): array
    {
        $locales = $this->plugins->locales() ?? array_map(
            static fn(Locale $locale): SiteLocale => new SiteLocale(
                $locale,
                isTranslatedByWordPress: true,
            ),
            [
                $this->coreTranslations->configuredLocale(),
                ...$this->coreTranslations->installedLocales(),
            ],
        );
        $byIdentifier = [];

        foreach ($locales as $locale) {
            $byIdentifier[$locale->locale()->identifier()] ??= $locale;
        }

        return array_values($byIdentifier);
    }

    /**
     * the locales that the filter returns for those found, each locale once.
     * an entry of another kind, or of a locale that an entry before it holds,
     * is left out, and a result that is no array leaves those found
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

                continue;
            }

            $identifier = $locale->locale()->identifier();

            if (isset($locales[$identifier])) {
                $this->wrongUseReports->report(
                    $functionName,
                    WrongUse::RepeatedLocalesEntry,
                    $identifier,
                );
            } else {
                $locales[$identifier] = $locale;
            }
        }

        return array_values($locales);
    }
}
