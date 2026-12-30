<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Infrastructure;

use Polunich\Zminna\Locale\Domain\IdentifierStandard;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Domain\LocaleMatcher;

/**
 * finds locales in lists of the names that WordPress has for them.
 * a list may come from the API of a translation plugin,
 * which may give a value of any type in its place
 *
 * @internal
 */
final class LocaleNames
{
    /**
     * the locale of each name, under the key of the name;
     * an entry that names no locale is left out.
     * none for a value that is no array
     *
     * @return array<array-key, Locale>
     */
    public static function localesFrom(mixed $names): array
    {
        $locales = [];

        foreach (is_array($names) ? $names : [] as $key => $name) {
            $locale = Locale::tryFromIdentifier(
                $name,
                IdentifierStandard::WordPress,
            );

            if ($locale !== null) {
                $locales[$key] = $locale;
            }
        }

        return $locales;
    }

    /**
     * the locales, as `localesFrom()` gives them,
     * of the names that the entries hold under the name key,
     * each under the key of its entry;
     * an entry that is no array, or has no such key, is left out
     *
     * @return array<array-key, Locale>
     */
    public static function localesFromEntries(
        string $nameKey,
        mixed $entries,
    ): array {
        $names = [];

        foreach (is_array($entries) ? $entries : [] as $key => $entry) {
            if (is_array($entry)) {
                $names[$key] = $entry[$nameKey] ?? null;
            }
        }

        return self::localesFrom($names);
    }

    /**
     * the name, as the list writes it, of the locale
     * whose translations serve the given one (see `LocaleMatcher`),
     * or null where the list names none
     */
    public static function nameOf(Locale $locale, mixed $names): ?string
    {
        // `localesFrom()` leaves out a name that is no text as well:
        // the filter tells the static analysis the type of the result
        $texts = array_filter(is_array($names) ? $names : [], is_string(...));
        $key = (new LocaleMatcher(self::localesFrom($texts)))
            ->bestMatchKey($locale);

        return $key === null ? null : $texts[$key];
    }
}
