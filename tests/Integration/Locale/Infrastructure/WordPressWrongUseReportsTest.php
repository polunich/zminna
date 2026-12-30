<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Locale\Infrastructure;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Locale\Application\Report\WrongUse;
use Polunich\Zminna\Locale\Infrastructure\WordPressWrongUseReports;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

final class WordPressWrongUseReportsTest extends WordPressTestCase
{
    /**
     * what the translation of every text of the plugin starts with
     */
    private const TRANSLATION_PREFIX = 'translated: ';

    /**
     * each wrong use with the arguments that its case names,
     * which hold markup, and with its message in English
     *
     * @return iterable<string, array{WrongUse, list<string>, string}>
     */
    public static function wrongUses(): iterable
    {
        yield 'early read' => [
            WrongUse::EarlyRead,
            [],
            'the locales of the site cannot be read before the end of the'
                . ' <code>init</code> action.',
        ];
        yield 'invalid page locale' => [
            WrongUse::InvalidPageLocale,
            ['<b>int</b>'],
            'the <code>zminna_page_locale</code> filter must return a'
                . ' <code>Polunich\Zminna\Locale\Domain\Locale</code>, a'
                . ' <code>Polunich\Zminna\Locale\Domain\SiteLocale</code>'
                . ' or the identifier of a locale, such as "de_DE",'
                . ' &lt;b&gt;int&lt;/b&gt; returned. the locale found for the'
                . ' page stays.',
        ];
        yield 'non-array locales' => [
            WrongUse::NonArrayLocales,
            ['<b>string</b>'],
            'the <code>zminna_locales</code> filter must return an array'
                . ' of locales, &lt;b&gt;string&lt;/b&gt; returned. the'
                . ' locales found for the site stay.',
        ];
        yield 'invalid entry of the locales' => [
            WrongUse::InvalidLocalesEntry,
            ['<b>string</b>'],
            'the <code>zminna_locales</code> filter returned an entry of'
                . ' type &lt;b&gt;string&lt;/b&gt;. each entry must be a'
                . ' <code>Polunich\Zminna\Locale\Domain\SiteLocale</code>.'
                . ' the entry is left out.',
        ];
        yield 'repeated entry of the locales' => [
            WrongUse::RepeatedLocalesEntry,
            ['<b>uk</b>'],
            'the <code>zminna_locales</code> filter returned the locale'
                . ' "&lt;b&gt;uk&lt;/b&gt;" more than once. the later one'
                . ' is left out.',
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
        self::assertSame([E_USER_NOTICE], array_column($errors, 'level'));
    }

    /**
     * @param list<string> $arguments
     */
    #[Test]
    #[DataProvider('wrongUses')]
    public function wordsAWrongUseInTheLocaleOfTheSite(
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

    /**
     * the text is the message without markup,
     * with the arguments unescaped
     */
    #[Test]
    public function givesTheTextOfAWrongUseAsItIs(): void
    {
        self::assertSame(
            'the zminna_page_locale filter must return a'
                . ' Polunich\Zminna\Locale\Domain\Locale, a'
                . ' Polunich\Zminna\Locale\Domain\SiteLocale or the identifier'
                . ' of a locale, such as "de_DE", <b>int</b> returned. the'
                . ' locale found for the page stays.',
            (new WordPressWrongUseReports())->text(
                WrongUse::InvalidPageLocale,
                '<b>int</b>',
            ),
        );
    }
}
