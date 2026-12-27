<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Infrastructure;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Source\Application\Report\WrongUse;
use Polunich\Zminna\Source\Domain\GrammarGuard;
use Polunich\Zminna\Source\Infrastructure\WordPressWrongUseReports;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

final class WordPressWrongUseReportsTest extends WordPressTestCase
{
    /**
     * what the translation of every text of the plugin starts with
     */
    private const TRANSLATION_PREFIX = 'translated: ';

    /**
     * the sentence on the names that a plugin or a theme registers
     */
    private const REGISTERED_NAME_RULE = 'a plugin or a theme registers a name'
        . ' with its namespace, such as "my-plugin/my-name", of lowercase'
        . ' letters, digits and dashes, without "--" or a product of numbers,'
        . ' such as "1x2".';

    /**
     * the sentence on the names of the arguments of a tag
     */
    private const NAME_RULE = 'a name is a lowercase letter, then lowercase'
        . ' letters, digits and "_".';

    /**
     * the sentence on the values of the arguments of a tag
     */
    private const VALUE_RULE = 'a value is one line of text in UTF-8, not'
        . ' empty, without a control character such as a tab, a space at'
        . ' either end, two spaces in a row, a no-break space, a zero-width'
        . ' space or a character reference of HTML.';

    private const RESERVED_NAMES_RULE = 'the names "source", "format" and'
        . ' those that start with "format_" are reserved.';

    /**
     * each wrong use with as many arguments as its case names,
     * each holding markup, and its message in English
     *
     * @return iterable<string, array{WrongUse, list<string>, string}>
     */
    public static function wrongUses(): iterable
    {
        yield 'early read' => [
            WrongUse::EarlyRead,
            [],
            'sources and formatters cannot be read before the end of the'
                . ' <code>init</code> action, as plugins and the theme register'
                . ' them after it.',
        ];
        yield 'late registration' => [
            WrongUse::LateSourceRegistration,
            ['Acme\<b>Source</b>'],
            'the source Acme\&lt;b&gt;Source&lt;/b&gt; cannot be registered'
                . ' outside the <code>zminna_register</code> action.',
        ];
        yield 'refused name' => [
            WrongUse::InvalidCustomSourceName,
            ['Acme\<b>Source</b>', '<b>acme</b>'],
            'the source Acme\&lt;b&gt;Source&lt;/b&gt; cannot be registered'
                . ' under the name "&lt;b&gt;acme&lt;/b&gt;". '
                . self::REGISTERED_NAME_RULE,
        ];
        yield 'taken name' => [
            WrongUse::TakenSourceName,
            [
                'Acme\<b>Source</b>',
                '<b>petstore/pet</b>',
                'Petstore\<b>Source</b>',
            ],
            'the source Acme\&lt;b&gt;Source&lt;/b&gt; cannot be registered'
                . ' under the name "&lt;b&gt;petstore/pet&lt;/b&gt;", which the'
                . ' source Petstore\&lt;b&gt;Source&lt;/b&gt; has.',
        ];
        yield 'late formatter registration' => [
            WrongUse::LateFormatterRegistration,
            ['Acme\<b>Formatter</b>'],
            'the formatter Acme\&lt;b&gt;Formatter&lt;/b&gt; cannot be'
                . ' registered outside the <code>zminna_register</code>'
                . ' action.',
        ];
        yield 'refused formatter name' => [
            WrongUse::InvalidCustomFormatterName,
            ['Acme\<b>Formatter</b>', '<b>acme</b>'],
            'the formatter Acme\&lt;b&gt;Formatter&lt;/b&gt; cannot be'
                . ' registered under the name "&lt;b&gt;acme&lt;/b&gt;". '
                . self::REGISTERED_NAME_RULE,
        ];
        yield 'taken formatter name' => [
            WrongUse::TakenFormatterName,
            [
                'Acme\<b>Formatter</b>',
                '<b>acme/price</b>',
                'Shop\<b>Formatter</b>',
            ],
            'the formatter Acme\&lt;b&gt;Formatter&lt;/b&gt; cannot be'
                . ' registered under the name "&lt;b&gt;acme/price&lt;/b&gt;",'
                . ' which the formatter Shop\&lt;b&gt;Formatter&lt;/b&gt; has.',
        ];
        yield 'non-array formatters' => [
            WrongUse::NonArrayFormatters,
            ['<b>string</b>'],
            'the <code>zminna_formatters</code> filter must return an array'
                . ' of formatters, &lt;b&gt;string&lt;/b&gt; returned. the'
                . ' built-in and the custom formatters stay.',
        ];
        yield 'non-formatter entry' => [
            WrongUse::InvalidFormattersEntry,
            ['<b>string</b>'],
            'the <code>zminna_formatters</code> filter returned an entry of'
                . ' type &lt;b&gt;string&lt;/b&gt;. each entry must implement'
                . ' <code>Polunich\Zminna\Source\Application\Formatter</code>.'
                . ' the entry is left out.',
        ];
        yield 'refused formatter entry' => [
            WrongUse::InvalidFormattersEntryName,
            ['<b>Acme\Price</b>', '<b>acme</b>'],
            'the <code>zminna_formatters</code> filter returned a formatter'
                . ' of type &lt;b&gt;Acme\Price&lt;/b&gt; with the name'
                . ' "&lt;b&gt;acme&lt;/b&gt;", which no formatter may have.'
                . ' the formatter is left out. ' . self::REGISTERED_NAME_RULE,
        ];
        yield 'repeated formatter entry' => [
            WrongUse::RepeatedFormattersEntry,
            ['<b>Acme\Price</b>', '<b>number</b>'],
            'the <code>zminna_formatters</code> filter returned a formatter'
                . ' of type &lt;b&gt;Acme\Price&lt;/b&gt; with the name'
                . ' "&lt;b&gt;number&lt;/b&gt;", which a formatter before it'
                . ' has. the later formatter is left out.',
        ];
        yield 'non-string value' => [
            WrongUse::NonStringValueText,
            ['<b>int</b>'],
            'the <code>zminna_value_text</code> filter must return a string,'
                . ' &lt;b&gt;int&lt;/b&gt; returned. the text before the'
                . ' filter stays.',
        ];
        yield 'value that is no UTF-8' => [
            WrongUse::NonUtf8ValueText,
            [],
            'the <code>zminna_value_text</code> filter must return'
                . ' well-formed UTF-8. the text before the filter stays.',
        ];
        yield 'non-array request data' => [
            WrongUse::NonArrayRequestData,
            ['<b>string</b>'],
            'the <code>zminna_request_data</code> filter must return an'
                . ' array, &lt;b&gt;string&lt;/b&gt; returned. the request'
                . ' data are empty.',
        ];
        yield 'invalid request data entry' => [
            WrongUse::InvalidRequestDataEntry,
            ['<b>array</b>', '<b>int</b>', '<b>0</b>'],
            'the <code>zminna_request_data</code> filter returned a value of'
                . ' type &lt;b&gt;array&lt;/b&gt; under the'
                . ' &lt;b&gt;int&lt;/b&gt; key &lt;b&gt;0&lt;/b&gt;. each'
                . ' entry must be a scalar under a string key. the entry is'
                . ' left out.',
        ];
        yield 'key of request data that is no string' => [
            WrongUse::NonStringRequestDataKey,
            ['<b>0</b>'],
            'the request data have the key &lt;b&gt;0&lt;/b&gt;, which PHP'
                . ' takes for an integer. each key must be a string that is no'
                . ' integer.',
        ];
        yield 'value of request data that is no scalar' => [
            WrongUse::NonScalarRequestDataValue,
            ['<b>"status"</b>', '<b>array</b>'],
            'the request data have a value of type &lt;b&gt;array&lt;/b&gt;'
                . ' under the key &lt;b&gt;&quot;status&quot;&lt;/b&gt;. each'
                . ' value must be a scalar.',
        ];
        yield 'name that no source may have' => [
            WrongUse::InvalidSourceName,
            ['<b>a</b>'],
            'no source may have the name "&lt;b&gt;a&lt;/b&gt;", so the'
                . ' operation is refused. a source has a name such as "post"'
                . ' or "my-plugin/my-source".',
        ];
        yield 'entry of the argument sets of a change' => [
            WrongUse::InvalidArgumentSetsEntry,
            ['<b>array</b>', '<b>0</b>'],
            'the argument sets of a change hold a value of type'
                . ' &lt;b&gt;array&lt;/b&gt; under the key'
                . ' &lt;b&gt;0&lt;/b&gt;, so the change is not announced.'
                . ' each entry must be a'
                . ' <code>Polunich\Zminna\Source\Domain\Lookup\ArgumentSet</code>.'
                . ' to announce every value of the source, pass null in place'
                . ' of the argument sets.',
        ];
        yield 'non-boolean readability' => [
            WrongUse::NonBooleanIsObjectValueReadable,
            ['<b>string</b>'],
            'the <code>zminna_is_object_value_readable</code> filter must'
                . ' return a boolean, &lt;b&gt;string&lt;/b&gt; returned. the value is'
                . ' refused.',
        ];
        yield 'unregistered source' => [
            WrongUse::SourceNotRegistered,
            ['<b>a</b>'],
            'no source is registered under the name "&lt;b&gt;a&lt;/b&gt;",'
                . ' so the search gives no values.',
        ];
        yield 'name that no formatter may have' => [
            WrongUse::InvalidFormatterName,
            ['<b>a</b>'],
            'no formatter may have the name "&lt;b&gt;a&lt;/b&gt;", so the'
                . ' tag is not written. a formatter has a name such as'
                . ' "number" or "my-plugin/my-formatter".',
        ];
        yield 'name of an argument' => [
            WrongUse::InvalidArgumentName,
            ['<b>a</b>'],
            'no argument of a source may have the name'
                . ' "&lt;b&gt;a&lt;/b&gt;". '
                . self::NAME_RULE . ' ' . self::RESERVED_NAMES_RULE,
        ];
        yield 'non-string argument' => [
            WrongUse::NonStringArgument,
            ['<b>a</b>', '<b>int</b>'],
            'the argument "&lt;b&gt;a&lt;/b&gt;" has a value of type'
                . ' &lt;b&gt;int&lt;/b&gt;, not a string.',
        ];
        yield 'value of an argument' => [
            WrongUse::InvalidArgumentValue,
            ['<b>a</b>', '<b>b</b>'],
            'the argument "&lt;b&gt;a&lt;/b&gt;" cannot have the value'
                . ' "&lt;b&gt;b&lt;/b&gt;". ' . self::VALUE_RULE,
        ];
        yield 'name of an argument of a formatter' => [
            WrongUse::InvalidFormatArgumentName,
            ['<b>a</b>'],
            'no argument of a formatter may have the name'
                . ' "&lt;b&gt;a&lt;/b&gt;", so the tag is not written. '
                . self::NAME_RULE,
        ];
        yield 'non-string argument of a formatter' => [
            WrongUse::NonStringFormatArgument,
            ['<b>a</b>', '<b>int</b>'],
            'the argument "&lt;b&gt;a&lt;/b&gt;" of the formatter has a value'
                . ' of type &lt;b&gt;int&lt;/b&gt;, not a string, so the tag'
                . ' is not written.',
        ];
        yield 'value of an argument of a formatter' => [
            WrongUse::InvalidFormatArgumentValue,
            ['<b>a</b>', '<b>b</b>'],
            'the argument "&lt;b&gt;a&lt;/b&gt;" of the formatter cannot have'
                . ' the value "&lt;b&gt;b&lt;/b&gt;", so the tag is not'
                . ' written. ' . self::VALUE_RULE,
        ];
        yield 'no tag' => [
            WrongUse::NoTag,
            ['<b>a</b>'],
            'the text "&lt;b&gt;a&lt;/b&gt;" is not exactly one self-closing'
                . ' or opening tag, so it has no preview.',
        ];
        yield 'defective tag' => [
            WrongUse::DefectiveTag,
            ['<b>a</b>', '<b>missing_end</b>'],
            'the text "&lt;b&gt;a&lt;/b&gt;" starts as a tag and is none:'
                . ' &lt;b&gt;missing_end&lt;/b&gt;. it has no preview.',
        ];
        yield 'locale outside the site' => [
            WrongUse::UnknownLocale,
            ['<b>de_DE</b>', '<b>en_US</b>'],
            'the locale "&lt;b&gt;de_DE&lt;/b&gt;" is none of the locales of'
                . ' the site, so the tag has no preview; the locales of the'
                . ' site are &lt;b&gt;en_US&lt;/b&gt;. add the locales of an'
                . ' unsupported translation plugin'
                . ' through the <code>zminna_locales</code> filter.',
        ];
    }

    #[Test]
    public function wordsEveryWrongUse(): void
    {
        $wrongUses = array_map(
            static fn(array $case): WrongUse => $case[0],
            iterator_to_array(self::wrongUses(), false),
        );

        self::assertSame(WrongUse::cases(), $wrongUses);
    }

    /**
     * @param list<string> $arguments
     */
    #[Test]
    #[DataProvider('wrongUses')]
    public function reportsAWrongUseAsANoticeWithItsArgumentsEscaped(
        WrongUse $wrongUse,
        array $arguments,
        string $message,
    ): void {
        $reports = self::reportsOf('doing_it_wrong_run');

        $errors = self::triggeredErrors(
            static fn() => (new WordPressWrongUseReports())->report(
                'Acme\Plugin::boot',
                $wrongUse,
                ...$arguments,
            ),
        );

        self::assertSame(
            [['Acme\Plugin::boot', $message, '1.0.0']],
            $reports->calls,
        );
        self::assertSame(
            [E_USER_NOTICE],
            array_column($errors, 'level'),
        );
    }

    /**
     * @param list<string> $arguments
     */
    #[Test]
    #[DataProvider('wrongUses')]
    public function wordsAWrongUseInTheLanguageOfTheSite(
        WrongUse $wrongUse,
        array $arguments,
        string $message,
    ): void {
        add_filter(
            'gettext_zminna',
            static fn(string $translation): string
                => self::TRANSLATION_PREFIX . $translation,
        );
        $reports = self::reportsOf('doing_it_wrong_run');

        self::triggeredErrors(
            static fn() => (new WordPressWrongUseReports())->report(
                'Acme\Plugin::boot',
                $wrongUse,
                ...$arguments,
            ),
        );

        self::assertSame(
            self::TRANSLATION_PREFIX . self::withTranslatedRules($message),
            $reports->calls[0][1] ?? null,
        );
    }

    /**
     * @return iterable<
     *     string,
     *     array{\Closure(GrammarGuard): void, non-empty-string},
     * >
     */
    public static function refusalsOfTheGuard(): iterable
    {
        yield 'a name' => [
            static fn(GrammarGuard $guard) => $guard->requireName('Id'),
            self::NAME_RULE,
        ];
        yield 'a reserved name' => [
            static fn(GrammarGuard $guard) => $guard
                ->requireArgumentName('source'),
            self::RESERVED_NAMES_RULE,
        ];
        yield 'a value' => [
            static fn(GrammarGuard $guard) => $guard->requireValue(''),
            self::VALUE_RULE,
        ];
    }

    /**
     * a sentence for translation stands in the call of `__()` itself,
     * so the reports repeat the rules that an exception of the domain states
     *
     * @param \Closure(GrammarGuard): void $require
     * @param non-empty-string $rule
     */
    #[Test]
    #[DataProvider('refusalsOfTheGuard')]
    public function statesARuleOfTheGrammarInTheWordsOfTheGuard(
        \Closure $require,
        string $rule,
    ): void {
        $message = '';

        try {
            $require(new GrammarGuard());
        } catch (\InvalidArgumentException $exception) {
            $message = $exception->getMessage();
        }

        self::assertStringEndsWith($rule, $message);
    }

    /**
     * the message with each sentence on a rule of the grammar translated,
     * which is a text of its own that several messages hold
     */
    private static function withTranslatedRules(string $message): string
    {
        $rules = [
            self::REGISTERED_NAME_RULE,
            self::NAME_RULE,
            self::VALUE_RULE,
        ];

        return str_replace(
            $rules,
            array_map(
                static fn(string $rule): string
                    => self::TRANSLATION_PREFIX . $rule,
                $rules,
            ),
            $message,
        );
    }
}
