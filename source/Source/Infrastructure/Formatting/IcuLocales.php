<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Infrastructure\Formatting;

use Locale as IntlLocale;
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
     * @var array<string, bool>
     */
    private array $holdsByCode = [];

    /**
     * whether intl is loaded and the data of ICU hold the locale
     * or a more general one, such as `de_DE` for `de_DE_formal`.
     * for any other, ICU gives data of another language or of none (`bundle()`)
     */
    public function holds(Locale $locale): bool
    {
        $code = $locale->code();

        return $this->holdsByCode[$code]
            ??= extension_loaded('intl') && self::hasBundle($code);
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
     * whether the data of ICU hold the locale of the code:
     * the code names a language and has a bundle.
     * false for a code that intl refuses
     */
    private static function hasBundle(string $code): bool
    {
        try {
            $language = IntlLocale::getPrimaryLanguage($code);

            return $language !== null
                && $language !== ''
                && self::bundle($code) !== null;
        } catch (\IntlException) {
            return false;
        }
    }
}
