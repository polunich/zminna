<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Replacement\Infrastructure;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Replacement\Application\Report\WrongUse;
use Polunich\Zminna\Replacement\Infrastructure\WordPressWrongUseReports;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

final class WordPressWrongUseReportsTest extends WordPressTestCase
{
    /**
     * what the translation of every text of the plugin starts with
     */
    private const TRANSLATION_PREFIX = 'translated: ';

    /**
     * each wrong use with arguments of the number its case names,
     * each holding markup, and its message in English
     *
     * @return iterable<string, array{WrongUse, list<string>, string}>
     */
    public static function wrongUses(): iterable
    {
        yield 'early read' => [
            WrongUse::EarlyRead,
            [],
            'the values of tags and the attributes that show them cannot be'
                . ' read before the end of the <code>init</code> action, as'
                . ' plugins and the theme narrow the attributes until then and'
                . ' register sources after it.',
        ];
        yield 'non-boolean keeps tags' => [
            WrongUse::NonBooleanKeepsTags,
            ['<b>string</b>'],
            'the <code>zminna_keeps_tags</code> filter must return a'
                . ' boolean, &lt;b&gt;string&lt;/b&gt; returned. tags are kept'
                . ' as written only in requests for the admin.',
        ];
        yield 'filter of the attributes that returns no array' => [
            WrongUse::NonArrayTextAttributes,
            ['<b>string</b>'],
            'the <code>zminna_text_attributes</code> filter must return an'
                . ' array of names of attributes, &lt;b&gt;string&lt;/b&gt;'
                . ' returned. the default attributes show a value.',
        ];
        yield 'attribute that the default does not hold' => [
            WrongUse::InvalidTextAttributesEntry,
            ['<b>href</b>'],
            'the <code>zminna_text_attributes</code> filter returned'
                . ' &lt;b&gt;href&lt;/b&gt;, which is no attribute that can'
                . ' show a value. a site may leave attributes out, never'
                . ' add one: nearly every other attribute holds an address,'
                . ' CSS, HTML or script. the entry is left out.',
        ];
        yield 'filter of the texts of scripts that returns no array' => [
            WrongUse::NonArrayInteractivityTexts,
            ['<b>string</b>'],
            'the <code>zminna_interactivity_texts</code> filter must return an'
                . ' array of JSONPaths by the store, &lt;b&gt;string&lt;/b&gt;'
                . ' returned. the default texts show a value.',
        ];
        yield 'entry of the texts of scripts that selects no string' => [
            WrongUse::InvalidInteractivityTextsEntry,
            ['<b>core/image</b>', '<b>title</b>'],
            'the <code>zminna_interactivity_texts</code> filter returned'
                . ' &lt;b&gt;title&lt;/b&gt; under'
                . ' &lt;b&gt;core/image&lt;/b&gt;. each entry must be a list of'
                . ' JSONPaths under the namespace of a store, each starting at'
                . ' $.state, $.config or $.context, such as'
                . ' <code>$.state.items[*].title</code>. the entry is left out.',
        ];
        yield 'string of a store with a placeholder that no query selects' => [
            WrongUse::UnnamedInteractivityText,
            ['<b>core/image</b>', '<b>$.state.url</b>'],
            'the string at &lt;b&gt;$.state.url&lt;/b&gt; of the store'
                . ' &lt;b&gt;core/image&lt;/b&gt; holds a placeholder of a tag,'
                . ' whose value the script does not get. if the script shows'
                . ' the string as text, add a JSONPath that selects it through'
                . ' the <code>zminna_interactivity_texts</code> filter.',
        ];
        yield 'filter of the isolated hooks that returns no array' => [
            WrongUse::NonArrayIsolatedHooks,
            ['<b>string</b>'],
            'the <code>zminna_isolated_hooks</code> filter must return an'
                . ' array of names of hooks, &lt;b&gt;string&lt;/b&gt; returned.'
                . ' the default hooks are isolated.',
        ];
        yield 'entry of the isolated hooks that cannot be isolated' => [
            WrongUse::InvalidIsolatedHooksEntry,
            ['<b>the_title</b>'],
            'the <code>zminna_isolated_hooks</code> filter returned'
                . ' &lt;b&gt;the_title&lt;/b&gt;. each entry must be the name of'
                . ' a hook, and not that of a filter that gives a text of the'
                . ' page. the entry is left out.',
        ];
        yield 'filter of the display filters that returns no array' => [
            WrongUse::NonArrayDisplayFilters,
            ['<b>string</b>'],
            'the <code>zminna_display_filters</code> filter must return an'
                . ' array of display filters, &lt;b&gt;string&lt;/b&gt;'
                . ' returned. the default display filters stay.',
        ];
        yield 'entry of the display filters that is none' => [
            WrongUse::InvalidDisplayFiltersEntry,
            ['<b>string</b>'],
            'the <code>zminna_display_filters</code> filter returned'
                . ' &lt;b&gt;string&lt;/b&gt;. each entry must be a'
                . ' <code>Polunich\Zminna\Replacement\Domain\DisplayFilter</code>.'
                . ' the entry is left out.',
        ];
        yield 'entries of one display filter that differ' => [
            WrongUse::ConflictingDisplayFilters,
            ['<b>the_title</b>'],
            'the <code>zminna_display_filters</code> filter returned the'
                . ' display filter &lt;b&gt;the_title&lt;/b&gt; with different'
                . ' priorities or text kinds, so its tags stay as written.'
                . ' return each display filter once.',
        ];
        yield 'filter of the texts of the REST API that returns no array' => [
            WrongUse::NonArrayRestTexts,
            ['<b>string</b>'],
            'the <code>zminna_rest_texts</code> filter must return an array'
                . ' of the texts of routes, &lt;b&gt;string&lt;/b&gt; returned.'
                . ' the tags of the responses stay as written.',
        ];
        yield 'entry of the texts of the REST API that is none' => [
            WrongUse::InvalidRestTextsEntry,
            ['<b>string</b>'],
            'the <code>zminna_rest_texts</code> filter returned'
                . ' &lt;b&gt;string&lt;/b&gt;. each entry must be a'
                . ' <code>Polunich\Zminna\Replacement\Domain\RouteTexts</code>.'
                . ' the entry is left out.',
        ];
        yield 'entry of the text kinds that is no text kind under a query' => [
            WrongUse::InvalidTextKindsEntry,
            ['<b>$.a</b>', '<b>string</b>'],
            'the text kinds of the data hold &lt;b&gt;string&lt;/b&gt; under'
                . ' &lt;b&gt;$.a&lt;/b&gt;. each entry must be a case of'
                . ' <code>Polunich\Zminna\Replacement\Domain\TextKind</code>'
                . ' under a JSONPath, such as <code>$.title</code>. nothing'
                . ' of the data is replaced.',
        ];
        yield 'query outside the grammar' => [
            WrongUse::UnsupportedQuery,
            ['<b>$[?@.a]</b>'],
            'the text kinds of the data hold a kind under'
                . ' &lt;b&gt;$[?@.a]&lt;/b&gt;, which is no JSONPath of'
                . ' RFC 9535 that selects by names, indices and wildcards alone;'
                . " <code>\$.items[*]['title']</code> is one. nothing"
                . ' of the data is replaced.',
        ];
        yield 'value with two text kinds' => [
            WrongUse::ConflictingTextKinds,
            ['<b>$[0]</b>'],
            'the text kinds of the data give the value at'
                . ' &lt;b&gt;$[0]&lt;/b&gt; both the kind HTML and the kind'
                . ' plain text, so its strings that take a kind from it stay'
                . ' as they are. give it one kind.',
        ];
        yield 'opaque value' => [
            WrongUse::OpaqueValue,
            ['<b>$[0]</b>', '<b>Closure</b>'],
            'the data holds a value of type &lt;b&gt;Closure&lt;/b&gt; at'
                . ' &lt;b&gt;$[0]&lt;/b&gt;. only the strings inside an'
                . ' array or a stdClass are replaced, so those inside this'
                . ' value stay as written. pass the value as an array, or give it'
                . ' the kind verbatim to keep it as it is.',
        ];
        yield 'value inside itself' => [
            WrongUse::RecursiveValue,
            ['<b>$[0]</b>'],
            'the data holds an array or an object inside itself at'
                . ' &lt;b&gt;$[0]&lt;/b&gt;, so the strings from there on stay'
                . ' as written. pass data that does not hold itself, or give'
                . ' the value the kind verbatim to keep it as it is.',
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
            self::TRANSLATION_PREFIX . $message,
            $reports->calls[0][1] ?? null,
        );
    }
}
