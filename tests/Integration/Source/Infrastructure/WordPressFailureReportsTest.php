<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Infrastructure;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Source\Application\Report\Failure;
use Polunich\Zminna\Source\Infrastructure\WordPressFailureReports;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

final class WordPressFailureReportsTest extends WordPressTestCase
{
    /**
     * what the translation of every text of the plugin starts with
     */
    private const TRANSLATION_PREFIX = 'translated: ';

    /**
     * each failure with as many arguments as its case names,
     * each holding markup, and its message in English
     *
     * @return iterable<string, array{Failure, list<string>, string}>
     */
    public static function failures(): iterable
    {
        yield 'listener threw' => [
            Failure::ListenerThrew,
            ['<b>Error</b>', '<b>broken.</b>'],
            'the sources and the formatters that the later listeners of the'
                . ' <code>zminna_register</code> action register are missing for'
                . ' this request, since a listener before them threw'
                . ' &lt;b&gt;Error&lt;/b&gt;: &lt;b&gt;broken.&lt;/b&gt;',
        ];
        yield 'source threw' => [
            Failure::SourceThrew,
            ['<b>Error</b>', '<b>broken.</b>'],
            'the tags of the source have no value, since it threw'
                . ' &lt;b&gt;Error&lt;/b&gt;: &lt;b&gt;broken.&lt;/b&gt;',
        ];
        yield 'source gave wrong keys' => [
            Failure::SourceGaveWrongKeys,
            [],
            'the source gave a key of request data that is not a string.'
                . ' its tags have no value for this request.',
        ];
        yield 'source gave wrong results' => [
            Failure::SourceGaveWrongResults,
            ['<b>2</b>'],
            'the source did not return a list of one result for each of its'
                . ' &lt;b&gt;2&lt;/b&gt; argument sets. its tags have no'
                . ' value.',
        ];
        yield 'source gave a reserved reason' => [
            Failure::SourceGaveReservedReason,
            ['<b>source_not_registered</b>'],
            'the source gave the reason'
                . ' "&lt;b&gt;source_not_registered&lt;/b&gt;", which a'
                . ' source may not give. the tag has no value.',
        ];
        yield 'source gave a value that is no UTF-8' => [
            Failure::SourceGaveNonUtf8Value,
            [],
            'the source gave a value that is not well-formed UTF-8. the tag'
                . ' has no value.',
        ];
        yield 'read led to itself' => [
            Failure::ReadLedToItself,
            ['<b>((zminna source=a /))</b>'],
            'the read of the tags &lt;b&gt;((zminna source=a /))&lt;/b&gt; led'
                . ' to a read of the same tags: a source, a formatter or a'
                . ' filter shows a text that holds them. they have no value in'
                . ' that text.',
        ];
        yield 'formatter threw' => [
            Failure::FormatterThrew,
            ['<b>Error</b>', '<b>broken.</b>'],
            'the tags that the formatter formats have no value, since it threw'
                . ' &lt;b&gt;Error&lt;/b&gt;: &lt;b&gt;broken.&lt;/b&gt;',
        ];
        yield 'formatter gave wrong types' => [
            Failure::FormatterGaveWrongTypes,
            [],
            'the formatter declared a type that is neither a class nor an'
                . ' interface. the tags that it formats have no value for'
                . ' this request.',
        ];
        yield 'formatter gave a typed value' => [
            Failure::FormatterGaveTypedValue,
            [],
            'the formatter returned a typed value, which only a source may'
                . ' return. the tag has no value.',
        ];
        yield 'formatter gave a reserved reason' => [
            Failure::FormatterGaveReservedReason,
            ['<b>formatter_failed</b>'],
            'the formatter gave the reason'
                . ' "&lt;b&gt;formatter_failed&lt;/b&gt;", which a formatter'
                . ' may not give. the tag has no value.',
        ];
        yield 'formatter gave a text that is no UTF-8' => [
            Failure::FormatterGaveNonUtf8Text,
            [],
            'the formatter gave a text that is not well-formed UTF-8. the'
                . ' tag has no value.',
        ];
        yield 'source threw in its description' => [
            Failure::SourceThrewInDescription,
            ['<b>Error</b>', '<b>a</b>'],
            'editors get no description of the source, since it threw'
                . ' &lt;b&gt;Error&lt;/b&gt; when it described itself:'
                . ' &lt;b&gt;a&lt;/b&gt;',
        ];
        yield 'source described a reserved parameter' => [
            Failure::SourceDescribedReservedParameter,
            ['<b>format</b>'],
            'editors get no description of the source, since it describes the'
                . ' parameter "&lt;b&gt;format&lt;/b&gt;", and no source gets'
                . ' an argument of that name: the names "source", "format"'
                . ' and those that start with "format_" are reserved.',
        ];
        yield 'source threw in its search' => [
            Failure::SourceThrewInSearch,
            ['<b>Error</b>', '<b>a</b>'],
            'the search gives no values, since the source threw'
                . ' &lt;b&gt;Error&lt;/b&gt;: &lt;b&gt;a&lt;/b&gt;',
        ];
        yield 'source gave wrong suggestions' => [
            Failure::SourceGaveWrongSuggestions,
            ['<b>10</b>'],
            'the source must return choices alone, at most'
                . ' &lt;b&gt;10&lt;/b&gt; of them. the search gives no'
                . ' values.',
        ];
        yield 'database failed' => [
            Failure::DatabaseFailed,
            ["Table '<b>posts</b>' doesn't exist"],
            'every value of the built-in sources that a change may have reached'
                . ' is announced as changed, since the database failed to tell'
                . ' which ones it reached: Table'
                . ' &#039;&lt;b&gt;posts&lt;/b&gt;&#039; doesn&#039;t exist',
        ];
        yield 'translations are not read' => [
            Failure::TranslationsUnread,
            ['<b>post</b>', "Table '<b>posts</b>' doesn't exist"],
            'the tags of the source "&lt;b&gt;post&lt;/b&gt;" show the objects'
                . ' of their IDs and not the translations of these, since the'
                . ' database failed to tell which objects translate them:'
                . ' Table &#039;&lt;b&gt;posts&lt;/b&gt;&#039; doesn&#039;t'
                . ' exist',
        ];
        yield 'numbers and dates fell back' => [
            Failure::NumbersAndDatesFellBack,
            ['<b>arg</b>', '<b>en-US</b>'],
            'numbers, dates and times in the locale &lt;b&gt;arg&lt;/b&gt;'
                . ' show as in the locale &lt;b&gt;en-US&lt;/b&gt;, since'
                . ' WordPress did not load &lt;b&gt;arg&lt;/b&gt; for the'
                . ' request and '
                . self::textByIntl(
                    loaded: 'the data of ICU of the extension'
                        . ' intl do not hold it. a version of ICU that holds'
                        . ' the locale shows them in the locale, and so does a'
                        . ' translation of WordPress in it where'
                        . ' determine_locale() gives the locale.',
                    missing: 'the extension intl, which holds the data of'
                        . ' locales, is not loaded. load the extension intl.',
                ),
        ];
        yield 'numbering system fell back' => [
            Failure::NumberingSystemFellBack,
            ['<b>ja-u-nu-jpan</b>', '<b>ja</b>'],
            'the keyword nu of the locale &lt;b&gt;ja-u-nu-jpan&lt;/b&gt;'
                . ' names a numbering system that has no digits, such as'
                . ' Roman numerals, or that the extension intl does not know,'
                . ' so numbers and money show as in the locale'
                . ' &lt;b&gt;ja&lt;/b&gt;; dates do too where intl does not'
                . ' know the system. name a numbering system with digits,'
                . ' such as latn.',
        ];
        yield 'money fell back' => [
            Failure::MoneyFellBack,
            ['<b>arg</b>'],
            'money in the locale &lt;b&gt;arg&lt;/b&gt; shows as the number'
                . ' and the code of its currency, since '
                . self::textByIntl(
                    loaded: 'the data of ICU of the extension intl do not hold'
                        . ' the locale. a version of ICU that holds the locale'
                        . ' shows the currency symbol.',
                    missing: 'the extension intl, which holds the currency'
                        . ' symbols, is not loaded. load the extension intl.',
                ),
        ];
    }

    #[Test]
    public function wordsEveryFailure(): void
    {
        $failures = array_map(
            static fn(array $case): Failure => $case[0],
            iterator_to_array(self::failures(), false),
        );

        self::assertSame(Failure::cases(), $failures);
    }

    /**
     * @param list<string> $arguments
     */
    #[Test]
    #[DataProvider('failures')]
    public function reportsAFailureWithItsArgumentsEscaped(
        Failure $failure,
        array $arguments,
        string $message,
    ): void {
        $level = $failure->allowsValues() ? E_USER_NOTICE : E_USER_WARNING;
        $reports = self::reportsOf('wp_trigger_error_run');

        $errors = self::triggeredErrors(
            static fn() => (new WordPressFailureReports())->report(
                'Petstore\PetSource::results',
                $failure,
                ...$arguments,
            ),
        );

        self::assertSame(
            [['Petstore\PetSource::results', $message, $level]],
            $reports->calls,
        );
        self::assertSame([$level], array_column($errors, 'level'));
        self::assertStringStartsWith(
            'Petstore\PetSource::results(): ',
            $errors[0]['message'],
        );
    }

    #[Test]
    public function reportsAsANoticeOnlyAPlainerFormOfTheValues(): void
    {
        self::assertSame(
            [
                Failure::TranslationsUnread,
                Failure::NumbersAndDatesFellBack,
                Failure::NumberingSystemFellBack,
                Failure::MoneyFellBack,
            ],
            array_values(array_filter(
                Failure::cases(),
                static fn(Failure $failure): bool => $failure->allowsValues(),
            )),
        );
    }

    #[Test]
    public function reportsTheTypeAndTheMessageOfWhatWasThrown(): void
    {
        $reports = self::reportsOf('wp_trigger_error_run');

        self::triggeredErrors(
            static fn() => (new WordPressFailureReports())->reportThrown(
                'Petstore\PetSource::results',
                Failure::SourceThrew,
                new \RuntimeException('no <b>pets</b>.'),
            ),
        );

        self::assertSame(
            [[
                'Petstore\PetSource::results',
                'the tags of the source have no value, since it threw'
                    . ' RuntimeException: no &lt;b&gt;pets&lt;/b&gt;.',
                E_USER_WARNING,
            ]],
            $reports->calls,
        );
    }

    /**
     * another locale and another failure are reports of their own;
     * another function that meets the same failure is not
     */
    #[Test]
    public function reportsOnceForTheSameFailureAndArguments(): void
    {
        $failureReports = new WordPressFailureReports();
        $reports = self::reportsOf('wp_trigger_error_run');

        $errors = self::triggeredErrors(
            static function () use ($failureReports): void {
                $numbers = Failure::NumbersAndDatesFellBack;
                $money = Failure::MoneyFellBack;
                $failureReports->reportOnce('first', $numbers, 'arg', 'en-US');
                $failureReports->reportOnce('second', $numbers, 'arg', 'en-US');
                $failureReports->reportOnce('third', $numbers, 'azb', 'en-US');
                $failureReports->reportOnce('fourth', $money, 'arg');
                $failureReports->reportOnce('fifth', $money, 'arg');
            },
        );

        self::assertSame(
            ['first', 'third', 'fourth'],
            array_column($reports->calls, 0),
        );
        self::assertCount(3, $errors);
    }

    /**
     * @param list<string> $arguments
     */
    #[Test]
    #[DataProvider('failures')]
    public function wordsAFailureInTheLocaleOfTheSite(
        Failure $failure,
        array $arguments,
        string $message,
    ): void {
        add_filter(
            'gettext_zminna',
            static fn(string $translation): string
                => self::TRANSLATION_PREFIX . $translation,
        );
        $reports = self::reportsOf('wp_trigger_error_run');

        self::triggeredErrors(
            static fn() => (new WordPressFailureReports())->report(
                'Petstore\PetSource::results',
                $failure,
                ...$arguments,
            ),
        );

        self::assertSame(
            self::TRANSLATION_PREFIX . $message,
            $reports->calls[0][1] ?? null,
        );
    }

    private static function textByIntl(string $loaded, string $missing): string
    {
        return extension_loaded('intl') ? $loaded : $missing;
    }
}
