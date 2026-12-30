<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Infrastructure;

use Polunich\Zminna\Shared\Application\Report\WrongUse as SharedWrongUse;
use Polunich\Zminna\Shared\Infrastructure\Report\WordPressWrongUseReports as SharedWordPressWrongUseReports;
use Polunich\Zminna\Source\Application\Formatter;
use Polunich\Zminna\Source\Application\Report\WrongUse;
use Polunich\Zminna\Source\Application\Report\WrongUseReports;
use Polunich\Zminna\Source\Domain\Lookup\ArgumentSet;

/**
 * words the wrong uses of the sources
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
                    'sources and formatters cannot be read before the end of the %s action, as plugins and the theme register them after it.',
                    'zminna',
                ),
                [$code('init')],
            ),
            WrongUse::LateSourceRegistration => vsprintf(
                /*
                 * translators: 1: the action that registers sources,
                 * 2: the type of a source
                 */
                __(
                    'the source %2$s cannot be registered outside the %1$s action.',
                    'zminna',
                ),
                [$code('zminna_register'), ...$arguments],
            ),
            WrongUse::InvalidCustomSourceName => vsprintf(
                /*
                 * translators: 1: the type of a source, 2: its name,
                 * 3: the sentence that tells which name a plugin
                 * or a theme registers
                 */
                __(
                    'the source %1$s cannot be registered under the name "%2$s". %3$s',
                    'zminna',
                ),
                [...$arguments, self::registeredNameRule()],
            ),
            WrongUse::TakenSourceName => vsprintf(
                /*
                 * translators: 1: the type of a source, 2: its name,
                 * 3: the type of the source that has the name
                 */
                __(
                    'the source %1$s cannot be registered under the name "%2$s", which the source %3$s has.',
                    'zminna',
                ),
                $arguments,
            ),
            WrongUse::LateFormatterRegistration => vsprintf(
                /*
                 * translators: 1: the action that registers formatters,
                 * 2: the type of a formatter
                 */
                __(
                    'the formatter %2$s cannot be registered outside the %1$s action.',
                    'zminna',
                ),
                [$code('zminna_register'), ...$arguments],
            ),
            WrongUse::InvalidCustomFormatterName => vsprintf(
                /*
                 * translators: 1: the type of a formatter, 2: its name,
                 * 3: the sentence that tells which name a plugin
                 * or a theme registers
                 */
                __(
                    'the formatter %1$s cannot be registered under the name "%2$s". %3$s',
                    'zminna',
                ),
                [...$arguments, self::registeredNameRule()],
            ),
            WrongUse::TakenFormatterName => vsprintf(
                /*
                 * translators: 1: the type of a formatter, 2: its name,
                 * 3: the type of the formatter that has the name
                 */
                __(
                    'the formatter %1$s cannot be registered under the name "%2$s", which the formatter %3$s has.',
                    'zminna',
                ),
                $arguments,
            ),
            WrongUse::NonArrayFormatters => vsprintf(
                /* translators: 1: the filter of formatters, 2: a type of PHP */
                __(
                    'the %1$s filter must return an array of formatters, %2$s returned. the built-in and the custom formatters stay.',
                    'zminna',
                ),
                [$code('zminna_formatters'), ...$arguments],
            ),
            WrongUse::InvalidFormattersEntry => vsprintf(
                /*
                 * translators: 1: the filter of formatters, 2: a type of PHP,
                 * 3: the interface of a formatter
                 */
                __(
                    'the %1$s filter returned an entry of type %2$s. each entry must implement %3$s. the entry is left out.',
                    'zminna',
                ),
                [
                    $code('zminna_formatters'),
                    ...$arguments,
                    $code(Formatter::class),
                ],
            ),
            WrongUse::InvalidFormattersEntryName => vsprintf(
                /*
                 * translators: 1: the filter of formatters,
                 * 2: the class of a formatter, 3: the name of a formatter,
                 * 4: the sentence that tells which name a plugin
                 * or a theme registers
                 */
                __(
                    'the %1$s filter returned a formatter of type %2$s with the name "%3$s", which no formatter may have. the formatter is left out. %4$s',
                    'zminna',
                ),
                [
                    $code('zminna_formatters'),
                    ...$arguments,
                    self::registeredNameRule(),
                ],
            ),
            WrongUse::RepeatedFormattersEntry => vsprintf(
                /*
                 * translators: 1: the filter of formatters,
                 * 2: the class of a formatter, 3: the name of a formatter
                 */
                __(
                    'the %1$s filter returned a formatter of type %2$s with the name "%3$s", which a formatter before it has. the later formatter is left out.',
                    'zminna',
                ),
                [$code('zminna_formatters'), ...$arguments],
            ),
            WrongUse::NonStringValueText => vsprintf(
                /* translators: 1: the filter of values, 2: a type of PHP */
                __(
                    'the %1$s filter must return a string, %2$s returned. the text before the filter stays.',
                    'zminna',
                ),
                [$code('zminna_value_text'), ...$arguments],
            ),
            WrongUse::NonUtf8ValueText => vsprintf(
                /* translators: %s: the filter of values */
                __(
                    'the %s filter must return well-formed UTF-8. the text before the filter stays.',
                    'zminna',
                ),
                [$code('zminna_value_text')],
            ),
            WrongUse::NonArrayRequestData => vsprintf(
                /*
                 * translators: 1: the filter of request data, 2: a type of PHP
                 */
                __(
                    'the %1$s filter must return an array, %2$s returned. the request data are empty.',
                    'zminna',
                ),
                [$code('zminna_request_data'), ...$arguments],
            ),
            WrongUse::InvalidRequestDataEntry => vsprintf(
                /*
                 * translators: 1: the filter of request data, 2: a type of PHP,
                 * 3: a type of PHP, 4: the key as JSON writes it
                 */
                __(
                    'the %1$s filter returned a value of type %2$s under the %3$s key %4$s. each entry must be a scalar under a string key. the entry is left out.',
                    'zminna',
                ),
                [$code('zminna_request_data'), ...$arguments],
            ),
            WrongUse::NonStringRequestDataKey => vsprintf(
                /* translators: %s: the key as JSON writes it */
                __(
                    'the request data have the key %s, which PHP takes for an integer. each key must be a string that is no integer.',
                    'zminna',
                ),
                $arguments,
            ),
            WrongUse::NonScalarRequestDataValue => vsprintf(
                /*
                 * translators: 1: the key as JSON writes it,
                 * 2: a type of PHP
                 */
                __(
                    'the request data have a value of type %2$s under the key %1$s. each value must be a scalar.',
                    'zminna',
                ),
                $arguments,
            ),
            WrongUse::InvalidSourceName => vsprintf(
                /* translators: %s: the name of a source */
                __(
                    'no source may have the name "%s", so the operation is refused. a source has a name such as "post" or "my-plugin/my-source".',
                    'zminna',
                ),
                $arguments,
            ),
            WrongUse::InvalidArgumentSetsEntry => vsprintf(
                /*
                 * translators: 1: a type of PHP, 2: the key as JSON writes it,
                 * 3: the class of an argument set
                 */
                __(
                    'the argument sets of a change hold a value of type %1$s under the key %2$s, so the change is not announced. each entry must be a %3$s. to announce every value of the source, pass null in place of the argument sets.',
                    'zminna',
                ),
                [
                    ...$arguments,
                    $code(ArgumentSet::class),
                ],
            ),
            WrongUse::NonBooleanIsObjectValueReadable => vsprintf(
                /*
                 * translators: 1: the filter of readable values,
                 * 2: a type of PHP
                 */
                __(
                    'the %1$s filter must return a boolean, %2$s returned. the value is refused.',
                    'zminna',
                ),
                [$code('zminna_is_object_value_readable'), ...$arguments],
            ),
            WrongUse::InvalidFormatterName => vsprintf(
                /* translators: %s: the name of a formatter */
                __(
                    'no formatter may have the name "%s", so the tag is not written. a formatter has a name such as "number" or "my-plugin/my-formatter".',
                    'zminna',
                ),
                $arguments,
            ),
            WrongUse::InvalidArgumentName => vsprintf(
                /*
                 * translators: 1: the name of an argument,
                 * 2: the sentence that tells what a name is
                 */
                __(
                    'no argument of a source may have the name "%1$s". %2$s the names "source", "format" and those that start with "format_" are reserved.',
                    'zminna',
                ),
                [...$arguments, self::nameRule()],
            ),
            WrongUse::NonStringArgument => vsprintf(
                /* translators: 1: the name of an argument, 2: a type of PHP */
                __(
                    'the argument "%1$s" has a value of type %2$s, not a string.',
                    'zminna',
                ),
                $arguments,
            ),
            WrongUse::InvalidArgumentValue => vsprintf(
                /*
                 * translators: 1: the name of an argument, 2: its value,
                 * 3: the sentence that tells what a value is
                 */
                __(
                    'the argument "%1$s" cannot have the value "%2$s". %3$s',
                    'zminna',
                ),
                [...$arguments, self::valueRule()],
            ),
            WrongUse::InvalidFormatArgumentName => vsprintf(
                /*
                 * translators: 1: the name of an argument of a formatter,
                 * 2: the sentence that tells what a name is
                 */
                __(
                    'no argument of a formatter may have the name "%1$s", so the tag is not written. %2$s',
                    'zminna',
                ),
                [...$arguments, self::nameRule()],
            ),
            WrongUse::NonStringFormatArgument => vsprintf(
                /*
                 * translators: 1: the name of an argument of a formatter,
                 * 2: a type of PHP
                 */
                __(
                    'the argument "%1$s" of the formatter has a value of type %2$s, not a string, so the tag is not written.',
                    'zminna',
                ),
                $arguments,
            ),
            WrongUse::InvalidFormatArgumentValue => vsprintf(
                /*
                 * translators: 1: the name of an argument of a formatter,
                 * 2: its value, 3: the sentence that tells what a value is
                 */
                __(
                    'the argument "%1$s" of the formatter cannot have the value "%2$s", so the tag is not written. %3$s',
                    'zminna',
                ),
                [...$arguments, self::valueRule()],
            ),
            WrongUse::NoTag => vsprintf(
                /* translators: %s: a text */
                __(
                    'the text "%s" is not exactly one self-closing or opening tag, so it has no preview.',
                    'zminna',
                ),
                $arguments,
            ),
            WrongUse::DefectiveTag => vsprintf(
                /* translators: 1: a text, 2: the defect of the text */
                __(
                    'the text "%1$s" starts as a tag and is none: %2$s. it has no preview.',
                    'zminna',
                ),
                $arguments,
            ),
            WrongUse::UnknownLocale => vsprintf(
                /*
                 * translators: 1: a text,
                 * 2: a list of identifiers of locales,
                 * 3: the filter of locales
                 */
                __(
                    'the locale "%1$s" is none of the locales of the site, so the tag has no preview; the locales of the site are %2$s. add the locales of an unsupported translation plugin through the %3$s filter.',
                    'zminna',
                ),
                [...$arguments, $code('zminna_locales')],
            ),
            WrongUse::SourceNotRegistered => vsprintf(
                /* translators: %s: the name of a source */
                __(
                    'no source is registered under the name "%s", so the search gives no values.',
                    'zminna',
                ),
                $arguments,
            ),
        };
    }

    /**
     * the names that `Names::acceptsCustom()` accepts
     */
    private static function registeredNameRule(): string
    {
        return __(
            'a plugin or a theme registers a name with its namespace, such as "my-plugin/my-name", of lowercase letters, digits and dashes, without "--" or a product of numbers, such as "1x2".',
            'zminna',
        );
    }

    /**
     * the names that `Grammar::acceptsArgumentName()` accepts,
     * in the words of `GrammarGuard`
     */
    private static function nameRule(): string
    {
        return __(
            'a name is a lowercase letter, then lowercase letters, digits and "_".',
            'zminna',
        );
    }

    /**
     * the values that `Grammar::acceptsValue()` accepts,
     * in the words of `GrammarGuard`
     */
    private static function valueRule(): string
    {
        return __(
            'a value is one line of text in UTF-8, not empty, without a control character such as a tab, a space at either end, two spaces in a row, a no-break space, a zero-width space or a character reference of HTML.',
            'zminna',
        );
    }
}
