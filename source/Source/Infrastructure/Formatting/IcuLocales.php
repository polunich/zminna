<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Infrastructure\Formatting;

use Polunich\Zminna\Locale\Domain\Locale;

/**
 * the locales that the data of ICU hold, through the extension intl:
 * CLDR, which browsers and operating systems format with.
 *
 * intl is an extension that a build of PHP may leave out:
 * its names are reached only after `holds()` finds it loaded
 * and holding the locale
 *
 * @internal
 */
final class IcuLocales
{
    /**
     * whether intl is loaded and the data of ICU hold the locale
     * or a more general one, such as `de-DE` for `de-DE-formal`.
     * for any other, ICU gives data of another language or of none,
     * which `bundle()` tells.
     * a locale that names no language is not held either:
     * ICU gives it the data of its root,
     * with a warning in some of its versions and without one in others
     */
    public function holds(Locale $locale): bool
    {
        return $locale->hasLanguage()
            && extension_loaded('intl')
            && self::hasBundle($locale->identifier());
    }

    /**
     * the bundle of the locale that ICU knows by the name,
     * or of a more general one.
     * null for a name that intl refuses, and where ICU holds neither:
     * it then gives, with a warning, the bundle of its default locale
     * or of its root, whose data are those of another language or of none
     *
     * @throws \IntlException for a name that intl refuses,
     *         on a site that has intl throw its errors
     */
    public static function bundle(string $name): ?\ResourceBundle
    {
        $bundle = \ResourceBundle::create($name, null);

        if ($bundle?->getErrorCode() === U_USING_DEFAULT_WARNING) {
            return null;
        }

        return $bundle;
    }

    /**
     * whether ICU has a bundle for the locale of the identifier
     * or for a more general one.
     * false for an identifier that intl refuses
     */
    private static function hasBundle(string $identifier): bool
    {
        try {
            return self::bundle($identifier) !== null;
        } catch (\IntlException) {
            return false;
        }
    }
}
