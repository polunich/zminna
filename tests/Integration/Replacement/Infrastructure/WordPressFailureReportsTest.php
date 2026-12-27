<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Replacement\Infrastructure;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Replacement\Application\Report\Failure;
use Polunich\Zminna\Replacement\Infrastructure\WordPressFailureReports;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

final class WordPressFailureReportsTest extends WordPressTestCase
{
    /**
     * what the translation of every text of the plugin starts with
     */
    private const TRANSLATION_PREFIX = 'translated: ';

    /**
     * each failure with arguments of the number its case names,
     * and its message in English
     *
     * @return iterable<string, array{Failure, list<string>, string}>
     */
    public static function failures(): iterable
    {
        yield 'tag processor gave no bounds' => [
            Failure::TagProcessorGaveNoBounds,
            [],
            'the tag processor of WordPress does not tell where its tokens'
                . ' stand, so no tag in HTML shows a value and its'
                . ' placeholders stay in it. update zminna to a version that'
                . ' supports this version of WordPress.',
        ];
        yield 'unreadable placeholder' => [
            Failure::TextHeldUnreadablePlaceholder,
            [],
            'a text holds a placeholder that is cut, has its letters in'
                . ' another case or is not signed with the keys of this site,'
                . ' so nothing shows in its place. cut a text by'
                . ' words, as wp_trim_words() does, change the case of its'
                . ' letters after zminna()->replacePlaceholders() puts the'
                . ' values into it, and empty the caches of rendered texts'
                . ' after the keys in wp-config.php change.',
        ];
        yield 'regular expression failed' => [
            Failure::RegularExpressionFailed,
            ['Backtrack limit exhausted'],
            'PHP gave up a search of a text by a regular expression'
                . ' (Backtrack limit exhausted), so no tag of that text shows'
                . ' a value and its placeholders stay in it. raise the limit'
                . ' that the message names in the configuration of PHP,'
                . ' pcre.backtrack_limit or pcre.recursion_limit, or turn'
                . ' pcre.jit off where it names the stack of the JIT.',
        ];
        yield 'too many copies' => [
            Failure::TextHeldTooManyCopies,
            [],
            'a text repeats placeholders of tags with long values, and the'
                . ' repeated values would add more than 1,000,000 bytes to it,'
                . ' so some of them show nothing. look for a text that a'
                . ' visitor or a source gives with copies of a placeholder.',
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
    public function reportsAFailureAsAWarning(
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
            [['Acme\Plugin::boot', $message, E_USER_WARNING]],
            $reports->calls,
        );
        self::assertSame([E_USER_WARNING], array_column($errors, 'level'));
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
    public function wordsAFailureInTheLanguageOfTheSite(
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
