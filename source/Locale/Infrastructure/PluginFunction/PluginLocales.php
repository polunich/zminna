<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Infrastructure\PluginFunction;

use Polunich\Zminna\Locale\Domain\Code;
use Polunich\Zminna\Locale\Domain\SiteLocale;

/**
 * reads locales from what the API of a translation plugin returns,
 * which may be a value of any type.
 * the plugin is one that leaves the translation to WordPress,
 * which translates the pages in each of the locales itself
 *
 * @internal
 */
final class PluginLocales
{
    /**
     * a locale for each code, in their order;
     * an entry that is no locale code is left out.
     * null for a value that is no array: the plugin offers no list
     *
     * @return list<SiteLocale>|null
     */
    public static function fromCodes(mixed $codes): ?array
    {
        if (!is_array($codes)) {
            return null;
        }

        $locales = [];

        foreach ($codes as $entry) {
            $code = Code::tryFrom($entry);

            if ($code !== null) {
                $locales[] = new SiteLocale(
                    $code->text(),
                    isTranslatedByWordPress: true,
                );
            }
        }

        return $locales;
    }

    /**
     * the locales, as `fromCodes()` gives them,
     * of the codes that the entries hold under the key;
     * an entry that is no array, or has no such key, is left out
     *
     * @return list<SiteLocale>|null
     */
    public static function fromEntries(string $key, mixed $entries): ?array
    {
        if (!is_array($entries)) {
            return null;
        }

        $codes = [];

        foreach ($entries as $entry) {
            if (is_array($entry)) {
                $codes[] = $entry[$key] ?? null;
            }
        }

        return self::fromCodes($codes);
    }
}
