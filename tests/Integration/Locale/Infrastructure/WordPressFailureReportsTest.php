<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Locale\Infrastructure;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Locale\Application\Report\Failure;
use Polunich\Zminna\Locale\Infrastructure\WordPressFailureReports;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

final class WordPressFailureReportsTest extends WordPressTestCase
{
    /**
     * what the translation of every text of the plugin starts with
     */
    private const TRANSLATION_PREFIX = 'translated: ';

    /**
     * each failure with the arguments that its case names,
     * and its message in English
     *
     * @return iterable<string, array{Failure, list<string>, string}>
     */
    public static function failures(): iterable
    {
        yield 'values went to translation' => [
            Failure::ValuesWentToTranslation,
            ['<Weglot>', '12'],
            '&lt;Weglot&gt; keeps no more words of this page untranslated, so'
                . ' it may translate 12 of the values of its tags, the'
                . ' longest of them. show fewer or shorter values on the page.',
        ];
        yield 'WordPress gave no locale' => [
            Failure::WordPressGaveNoLocale,
            ['<b>de DE</b>', 'en-US'],
            'WordPress gives "&lt;b&gt;de DE&lt;/b&gt;" as its locale, which'
                . ' is no name of a locale, so values show as in the locale'
                . ' en-US. the name of a locale is a language, with a script,'
                . ' a region and variants after it where it has them, each'
                . ' after "_", such as "uk" or "de_DE". check the language of'
                . ' the site and the plugins that filter the locale.',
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
     * the values show all the same, in a plainer form
     *
     * @param list<string> $arguments
     */
    #[Test]
    #[DataProvider('failures')]
    public function reportsAFailureAsANoticeWithItsArgumentsEscaped(
        Failure $failure,
        array $arguments,
        string $message,
    ): void {
        $reports = self::reportsOf('wp_trigger_error_run');

        $errors = self::triggeredErrors(
            static fn() => (new WordPressFailureReports())->report(
                'Acme\Plugin::boot',
                $failure,
                ...$arguments,
            ),
        );

        self::assertSame(
            [['Acme\Plugin::boot', $message, E_USER_NOTICE]],
            $reports->calls,
        );
        self::assertSame([E_USER_NOTICE], array_column($errors, 'level'));
        self::assertStringStartsWith(
            'Acme\Plugin::boot(): ',
            $errors[0]['message'],
        );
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
                'Acme\Plugin::boot',
                $failure,
                ...$arguments,
            ),
        );

        self::assertSame(
            self::TRANSLATION_PREFIX . $message,
            $reports->calls[0][1] ?? null,
        );
    }
}
