<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Infrastructure;

use Polunich\Zminna\Shared\Application\Report\Failure as SharedFailure;
use Polunich\Zminna\Shared\Infrastructure\Report\HtmlMessage;
use Polunich\Zminna\Shared\Infrastructure\Report\WordPressFailureReports as SharedWordPressFailureReports;
use Polunich\Zminna\Source\Application\Report\Failure;
use Polunich\Zminna\Source\Application\Report\FailureReports;

/**
 * words the failures of listeners, sources, formatters,
 * the database and the data of locales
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
            Failure::ListenerThrew => vsprintf(
                /*
                 * translators: 1: the action that registers sources,
                 * 2: the type of an error, 3: the message of the error
                 */
                __(
                    'the sources and the formatters that the later listeners of the %1$s action register are missing for this request, since a listener before them threw %2$s: %3$s',
                    'zminna',
                ),
                [HtmlMessage::code('zminna_register'), ...$arguments],
            ),
            Failure::SourceThrew => vsprintf(
                /*
                 * translators: 1: the type of an error,
                 * 2: the message of the error
                 */
                __(
                    'the tags of the source have no value, since it threw %1$s: %2$s',
                    'zminna',
                ),
                $arguments,
            ),
            Failure::SourceGaveWrongKeys => __(
                'the source gave a key of request data that is not a string. its tags have no value for this request.',
                'zminna',
            ),
            Failure::SourceGaveWrongResults => vsprintf(
                /* translators: %s: the number of argument sets */
                __(
                    'the source did not return a list of one result for each of its %s argument sets. its tags have no value.',
                    'zminna',
                ),
                $arguments,
            ),
            Failure::SourceGaveReservedReason => vsprintf(
                /* translators: %s: a reason why a tag has no value */
                __(
                    'the source gave the reason "%s", which a source may not give. the tag has no value.',
                    'zminna',
                ),
                $arguments,
            ),
            Failure::SourceGaveNonUtf8Value => __(
                'the source gave a value that is not well-formed UTF-8. the tag has no value.',
                'zminna',
            ),
            Failure::ReadLedToItself => vsprintf(
                /* translators: %s: the tags, as written */
                __(
                    'the read of the tags %s led to a read of the same tags: a source, a formatter or a filter shows a text that holds them. they have no value in that text.',
                    'zminna',
                ),
                $arguments,
            ),
            Failure::FormatterThrew => vsprintf(
                /*
                 * translators: 1: the type of an error,
                 * 2: the message of the error
                 */
                __(
                    'the tags that the formatter formats have no value, since it threw %1$s: %2$s',
                    'zminna',
                ),
                $arguments,
            ),
            Failure::FormatterGaveWrongTypes => __(
                'the formatter declared a type that is neither a class nor an interface. the tags that it formats have no value for this request.',
                'zminna',
            ),
            Failure::FormatterGaveTypedValue => __(
                'the formatter returned a typed value, which only a source may return. the tag has no value.',
                'zminna',
            ),
            Failure::FormatterGaveReservedReason => vsprintf(
                /* translators: %s: a reason why a tag has no value */
                __(
                    'the formatter gave the reason "%s", which a formatter may not give. the tag has no value.',
                    'zminna',
                ),
                $arguments,
            ),
            Failure::FormatterGaveNonUtf8Text => __(
                'the formatter gave a text that is not well-formed UTF-8. the tag has no value.',
                'zminna',
            ),
            Failure::SourceThrewInDescription => vsprintf(
                /*
                 * translators: 1: the type of an error,
                 * 2: the message of the error
                 */
                __(
                    'editors get no description of the source, since it threw %1$s when it described itself: %2$s',
                    'zminna',
                ),
                $arguments,
            ),
            Failure::SourceDescribedReservedParameter => vsprintf(
                /* translators: %s: the name of a parameter */
                __(
                    'editors get no description of the source, since it describes the parameter "%s", and no source gets an argument of that name: the names "source", "format" and those that start with "format_" are reserved.',
                    'zminna',
                ),
                $arguments,
            ),
            Failure::SourceThrewInSearch => vsprintf(
                /*
                 * translators: 1: the type of an error,
                 * 2: the message of the error
                 */
                __(
                    'the search gives no values, since the source threw %1$s: %2$s',
                    'zminna',
                ),
                $arguments,
            ),
            Failure::SourceGaveWrongSuggestions => vsprintf(
                /*
                 * translators: %s: the number of values
                 * that a search asks for
                 */
                __(
                    'the source must return choices alone, at most %s of them. the search gives no values.',
                    'zminna',
                ),
                $arguments,
            ),
            Failure::DatabaseFailed => vsprintf(
                /* translators: %s: the message of the database */
                __(
                    'every value of the built-in sources that a change may have reached is announced as changed, since the database failed to tell which ones it reached: %s',
                    'zminna',
                ),
                $arguments,
            ),
            Failure::TranslationsUnread => vsprintf(
                /*
                 * translators: 1: the name of a source, such as post,
                 * 2: the message of the database
                 */
                __(
                    'the tags of the source "%1$s" show the objects of their IDs and not the translations of these, since the database failed to tell which objects translate them: %2$s',
                    'zminna',
                ),
                $arguments,
            ),
            Failure::NumbersAndDatesFellBack => vsprintf(
                self::numbersFallback(),
                $arguments,
            ),
            Failure::NumberingSystemFellBack => vsprintf(
                /*
                 * translators: 1: a locale with a numbering system,
                 * such as ja-JP-u-nu-jpan,
                 * 2: the locale without it, such as ja-JP
                 */
                __(
                    'the keyword nu of the locale %1$s names a numbering system that has no digits, such as Roman numerals, or that the extension intl does not know, so numbers and money show as in the locale %2$s; dates do too where intl does not know the system. name a numbering system with digits, such as latn.',
                    'zminna',
                ),
                $arguments,
            ),
            Failure::MoneyFellBack => vsprintf(
                self::moneyFallback(),
                $arguments,
            ),
        };
    }

    private static function numbersFallback(): string
    {
        if (extension_loaded('intl')) {
            /*
             * translators: 1: a locale, such as de-DE,
             * 2: the locale of WordPress
             */
            return __(
                'numbers, dates and times in the locale %1$s show as in the locale %2$s, since WordPress did not load %1$s for the request and the data of ICU of the extension intl do not hold it. a version of ICU that holds the locale shows them in the locale, and so does a translation of WordPress in it where determine_locale() gives the locale.',
                'zminna',
            );
        }

        /*
         * translators: 1: a locale, such as de-DE,
         * 2: the locale of WordPress
         */
        return __(
            'numbers, dates and times in the locale %1$s show as in the locale %2$s, since WordPress did not load %1$s for the request and the extension intl, which holds the data of locales, is not loaded. load the extension intl.',
            'zminna',
        );
    }

    private static function moneyFallback(): string
    {
        if (extension_loaded('intl')) {
            /* translators: %s: a locale, such as de-DE */
            return __(
                'money in the locale %s shows as the number and the code of its currency, since the data of ICU of the extension intl do not hold the locale. a version of ICU that holds the locale shows the currency symbol.',
                'zminna',
            );
        }

        /* translators: %s: a locale, such as de-DE */
        return __(
            'money in the locale %s shows as the number and the code of its currency, since the extension intl, which holds the currency symbols, is not loaded. load the extension intl.',
            'zminna',
        );
    }
}
