<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Infrastructure\PluginFunction;

use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Domain\SiteLocale;
use Polunich\Zminna\Locale\Infrastructure\LocaleNames;

/**
 * the locales of a site as the API of its translation plugin lists them,
 * for a plugin that names a locale as WordPress does
 * and has WordPress translate the pages in each of them.
 * the API may give a value of any type in place of a list
 *
 * @internal
 */
final class PluginLocales
{
    /**
     * a locale for each name, in their order;
     * an entry that names no locale is left out.
     * null for a value that is no array: the plugin offers no list
     *
     * @return list<SiteLocale>|null
     */
    public static function fromNames(mixed $names): ?array
    {
        return is_array($names)
            ? self::siteLocales(LocaleNames::localesFrom($names))
            : null;
    }

    /**
     * the locales, as `fromNames()` gives them,
     * of the names that the entries hold under the key;
     * an entry that is no array, or has no such key, is left out
     *
     * @return list<SiteLocale>|null
     */
    public static function fromEntries(string $key, mixed $entries): ?array
    {
        return is_array($entries)
            ? self::siteLocales(LocaleNames::localesFromEntries($key, $entries))
            : null;
    }

    /**
     * @param array<Locale> $locales
     *
     * @return list<SiteLocale>
     */
    private static function siteLocales(array $locales): array
    {
        return array_map(
            static fn(Locale $locale): SiteLocale => new SiteLocale(
                $locale,
                isTranslatedByWordPress: true,
            ),
            array_values($locales),
        );
    }
}
