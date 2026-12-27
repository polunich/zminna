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
            Failure::WordPressGaveNoLocaleCode => vsprintf(
                /* translators: %s: the name that WordPress gives a locale */
                __(
                    'WordPress names its locale "%s", which is no locale code, so values show as in en_US. a locale code is letters, then parts of letters and digits after "_" or "-", such as "de_DE". check the language of the site and the plugins that filter the locale.',
                    'zminna',
                ),
                $arguments,
            ),
        };
    }
}
