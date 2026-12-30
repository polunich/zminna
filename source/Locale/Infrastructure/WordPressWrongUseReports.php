<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Infrastructure;

use Polunich\Zminna\Locale\Application\Report\WrongUse;
use Polunich\Zminna\Locale\Application\Report\WrongUseReports;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Domain\SiteLocale;
use Polunich\Zminna\Shared\Application\Report\WrongUse as SharedWrongUse;
use Polunich\Zminna\Shared\Infrastructure\Report\WordPressWrongUseReports as SharedWordPressWrongUseReports;

/**
 * words the wrong uses of the locales
 *
 * @internal
 *
 * @extends SharedWordPressWrongUseReports<WrongUse>
 */
final readonly class WordPressWrongUseReports extends SharedWordPressWrongUseReports implements WrongUseReports
{
    protected function message(
        SharedWrongUse $wrongUse,
        array $arguments,
        \Closure $code,
    ): string {
        return match ($wrongUse) {
            WrongUse::EarlyRead => vsprintf(
                /* translators: %s: the init action */
                __(
                    'the locales of the site cannot be read before the end of the %s action.',
                    'zminna',
                ),
                [$code('init')],
            ),
            WrongUse::InvalidPageLocale => vsprintf(
                /*
                 * translators: 1: the filter of the locale of the page,
                 * 2: the class of a locale,
                 * 3: the class of a locale of the site,
                 * 4: a type of PHP or a text
                 */
                __(
                    'the %1$s filter must return a %2$s, a %3$s or the identifier of a locale, such as "de_DE", %4$s returned. the locale found for the page stays.',
                    'zminna',
                ),
                [
                    $code('zminna_page_locale'),
                    $code(Locale::class),
                    $code(SiteLocale::class),
                    ...$arguments,
                ],
            ),
            WrongUse::NonArrayLocales => vsprintf(
                /*
                 * translators: 1: the filter of locales, 2: a type of PHP
                 */
                __(
                    'the %1$s filter must return an array of locales, %2$s returned. the locales found for the site stay.',
                    'zminna',
                ),
                [$code('zminna_locales'), ...$arguments],
            ),
            WrongUse::InvalidLocalesEntry => vsprintf(
                /*
                 * translators: 1: the filter of locales, 2: a type of PHP,
                 * 3: the class of a locale of the site
                 */
                __(
                    'the %1$s filter returned an entry of type %2$s. each entry must be a %3$s. the entry is left out.',
                    'zminna',
                ),
                [
                    $code('zminna_locales'),
                    ...$arguments,
                    $code(SiteLocale::class),
                ],
            ),
            WrongUse::RepeatedLocalesEntry => vsprintf(
                /*
                 * translators: 1: the filter of locales,
                 * 2: the identifier of a locale
                 */
                __(
                    'the %1$s filter returned the locale "%2$s" more than once. the later one is left out.',
                    'zminna',
                ),
                [$code('zminna_locales'), ...$arguments],
            ),
        };
    }
}
