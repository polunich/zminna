<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Infrastructure;

use Polunich\Zminna\Locale\Application\CoreTranslations;
use Polunich\Zminna\Locale\Application\Report\Failure;
use Polunich\Zminna\Locale\Application\Report\FailureReports;
use Polunich\Zminna\Locale\Domain\IdentifierStandard;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Domain\PageLocale;
use Polunich\Zminna\Shared\Application\Sites;

/**
 * reads and switches the locale through the functions of WordPress,
 * which name a locale by the name of its language pack.
 * a text that names no locale is reported once in a request
 * and read as the locale that is built into WordPress
 *
 * @internal
 */
final readonly class WordPressCoreTranslations implements CoreTranslations
{
    /**
     * the option of a site and of a network that names its locale,
     * empty for the one that is built into WordPress
     */
    private const LOCALE_OPTION = 'WPLANG';

    public function __construct(
        private FailureReports $failureReports,
        private Sites $sites,
    ) {}

    public function determinedLocale(): Locale
    {
        return $this->locale(__METHOD__, determine_locale());
    }

    public function translationLocale(): Locale
    {
        return $this->locale(
            __METHOD__,
            \WP_Translation_Controller::get_instance()->get_locale(),
        );
    }

    public function configuredLocale(): Locale
    {
        $isServing = $this->sites->currentId() === $this->sites->servingId();

        return $this->locale(
            __METHOD__,
            $isServing ? get_locale() : self::nameInTheSettings(),
        );
    }

    /**
     * the list that the locale switcher of WordPress builds, read again:
     * the switcher keeps its own copy private.
     * a language pack whose name names no locale is left out
     */
    public function installedLocales(): array
    {
        $locales = [];

        foreach (LocaleNames::localesFrom(self::installedNames()) as $locale) {
            $locales[$locale->identifier()] = $locale;
        }

        return array_values($locales);
    }

    /**
     * WordPress switches to a locale by the very name of its language pack,
     * so the name of the locale is found among the installed ones
     */
    public function switchLocale(Locale $locale): bool
    {
        $name = LocaleNames::nameOf($locale, self::installedNames());

        return $name !== null && switch_to_locale($name);
    }

    public function restoreLocale(): void
    {
        restore_previous_locale();
    }

    /**
     * the name of the locale in the settings of the current site,
     * or in those of the network where the site has none.
     * `get_locale()` reads these settings once in a request,
     * so after `switch_to_blog()` it still gives the name of the former site.
     * the filter `locale` is left out,
     * since its callbacks are those of the site that serves the request
     */
    private static function nameInTheSettings(): string
    {
        $name = get_option(self::LOCALE_OPTION);

        if ($name === false) {
            $name = get_site_option(self::LOCALE_OPTION);
        }

        return is_string($name) && $name !== ''
            ? $name
            : self::builtInName();
    }

    /**
     * @param string $functionName the method that read the name
     */
    private function locale(string $functionName, string $name): Locale
    {
        $locale = Locale::tryFromIdentifier(
            $name,
            IdentifierStandard::WordPress,
        );

        if ($locale !== null) {
            return $locale;
        }

        $builtIn = PageLocale::builtIntoWordPress()->locale();
        $this->failureReports->reportOnce(
            $functionName,
            Failure::WordPressGaveNoLocale,
            $name,
            $builtIn->identifier(),
        );

        return $builtIn;
    }

    /**
     * the names of the locales that WordPress may switch to:
     * the one that is built into it
     * and those of the installed language packs
     *
     * @return list<string>
     */
    private static function installedNames(): array
    {
        return [
            self::builtInName(),
            ...array_values(get_available_languages()),
        ];
    }

    private static function builtInName(): string
    {
        return PageLocale::builtIntoWordPress()
            ->locale()
            ->identifier(IdentifierStandard::WordPress);
    }
}
