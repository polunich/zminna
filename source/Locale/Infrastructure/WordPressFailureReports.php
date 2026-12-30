<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Infrastructure;

use Polunich\Zminna\Locale\Application\Report\Failure;
use Polunich\Zminna\Locale\Application\Report\FailureReports;
use Polunich\Zminna\Shared\Application\Report\Failure as SharedFailure;
use Polunich\Zminna\Shared\Infrastructure\Report\WordPressFailureReports as SharedWordPressFailureReports;

/**
 * words the failures of what the locale of a page relies on
 *
 * @internal
 *
 * @extends SharedWordPressFailureReports<Failure>
 */
final class WordPressFailureReports extends SharedWordPressFailureReports implements FailureReports
{
    protected function message(
        SharedFailure $failure,
        array $arguments,
    ): string {
        return match ($failure) {
            Failure::ValuesWentToTranslation => vsprintf(
                /*
                 * translators: 1: the name of a plugin, such as Weglot,
                 * 2: a number of values
                 */
                __(
                    '%1$s keeps no more words of this page untranslated, so it may translate %2$s of the values of its tags, the longest of them. show fewer or shorter values on the page.',
                    'zminna',
                ),
                $arguments,
            ),
            Failure::WordPressGaveNoLocale => vsprintf(
                /*
                 * translators: 1: the text that WordPress gives as its locale,
                 * 2: a locale, such as en-US
                 */
                __(
                    'WordPress gives "%1$s" as its locale, which is no name of a locale, so values show as in the locale %2$s. the name of a locale is a language, with a script, a region and variants after it where it has them, each after "_", such as "uk" or "de_DE". check the language of the site and the plugins that filter the locale.',
                    'zminna',
                ),
                $arguments,
            ),
        };
    }
}
