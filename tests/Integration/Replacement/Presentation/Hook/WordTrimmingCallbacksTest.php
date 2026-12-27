<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Replacement\Presentation\Hook;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Replacement\Application\Replacer\Replacer;
use Polunich\Zminna\Replacement\Application\Trimming\DropCutPlaceholder;
use Polunich\Zminna\Replacement\Infrastructure\WordPressWordTrimming;
use Polunich\Zminna\Replacement\Presentation\Hook\WordTrimmingCallbacks;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

/**
 * the trims of `wp_trim_words()` around the placeholders of a replacer
 */
final class WordTrimmingCallbacksTest extends WordPressTestCase
{
    /**
     * the placeholder that stands after the cut
     * was set aside before the one that is cut
     */
    #[Test]
    public function dropsTheCutPlaceholderWhereverTheOthersStand(): void
    {
        $trimmed = self::insideACall(
            '((zminna source=c /)) ((zminna source=a /))',
            static function (string $placeholders): string {
                [$after, $cut] = explode(' ', $placeholders);

                return self::trimmedToCharacters(
                    'x ' . $cut . ' ' . $after,
                    5,
                    '...',
                );
            },
        );

        self::assertSame('x ...', $trimmed);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function bytesKeptOfAPlaceholder(): iterable
    {
        for ($count = 1; $count < strlen('((zminna source=a /))'); $count++) {
            yield "{$count} kept" => [$count];
        }
    }

    /**
     * the cut may fall in the prefix of the placeholder too
     */
    #[Test]
    #[DataProvider('bytesKeptOfAPlaceholder')]
    public function dropsThePlaceholderWhereverTheTrimCutsIt(
        int $keptByteCount,
    ): void {
        $trimmed = self::insideACall(
            '((zminna source=a /))',
            static fn(string $cut): string => self::trimmedToCharacters(
                'x ' . $cut . ' y',
                strlen('x ') + $keptByteCount,
                '...',
            ),
        );

        self::assertSame('x ...', $trimmed);
    }

    #[Test]
    public function keepsAPlaceholderThatATrimByCharactersKeepsWhole(): void
    {
        $placeholder = null;
        $trimmed = self::insideACall(
            '((zminna source=a /))',
            static function (string $placed) use (&$placeholder): string {
                $placeholder = $placed;

                return self::trimmedToCharacters(
                    'x ' . $placed . ' y',
                    strlen('x ' . $placed),
                    '...',
                );
            },
        );

        self::assertIsString($placeholder);
        self::assertSame('x ' . $placeholder . '...', $trimmed);
    }

    #[Test]
    public function keepsATextThatATrimCutsBeforeEveryPlaceholder(): void
    {
        $trimmed = self::insideACall(
            '((zminna source=a /))',
            static fn(string $placeholder): string => self::trimmedToCharacters(
                'abc def ' . $placeholder,
                3,
                '...',
            ),
        );

        self::assertSame('abc...', $trimmed);
    }

    #[Test]
    public function dropsTheCutPlaceholderOfANestedCall(): void
    {
        $replacer = self::trimmedReplacer();
        self::addDisplayFilter($replacer, 'test_inner');
        self::addDisplayFilter($replacer, 'test_outer');
        $trimmed = null;
        add_filter(
            'test_inner',
            static function (string $cut) use (&$trimmed): string {
                $trimmed = self::trimmedToCharacters('x ' . $cut, 5, '...');

                return $cut;
            },
        );
        add_filter('test_outer', static function (string $outer): string {
            apply_filters('test_inner', '((zminna source=c /))');

            return $outer;
        });

        apply_filters('test_outer', '((zminna source=a /))');

        self::assertSame('x ...', $trimmed);
    }

    /**
     * the trim runs in the call nested in the enclosing one
     */
    #[Test]
    public function dropsTheCutPlaceholderOfAnEnclosingCall(): void
    {
        $replacer = self::trimmedReplacer();
        self::addDisplayFilter($replacer, 'test_inner');
        self::addDisplayFilter($replacer, 'test_outer');
        $outer = '';
        $trimmed = null;
        add_filter(
            'test_inner',
            static function (string $inner) use (&$outer, &$trimmed): string {
                $trimmed = self::trimmedToCharacters('x ' . $outer, 5, '...');

                return $inner;
            },
        );
        add_filter(
            'test_outer',
            static function (string $text) use (&$outer): string {
                $outer = $text;
                apply_filters('test_inner', '((zminna source=c /))');

                return $text;
            },
        );

        apply_filters('test_outer', '((zminna source=a /))');

        self::assertSame('x ...', $trimmed);
    }

    /**
     * the callbacks that a site adds to `wp_trim_words`
     * see the trimmed text without the remains of the placeholder
     */
    #[Test]
    public function dropsTheCutPlaceholderBeforeOtherCallbacks(): void
    {
        add_filter(
            'wp_trim_words',
            static fn(string $text): string => $text . '!',
            5,
        );

        $trimmed = self::insideACall(
            '((zminna source=a /))',
            static fn(string $cut): string
                => self::trimmedToCharacters('x ' . $cut, 5, '...'),
        );

        self::assertSame('x ...!', $trimmed);
    }

    /**
     * the text ends with the string that a trim appends to a text it cuts,
     * as if a trim by characters had cut the placeholder
     */
    #[Test]
    public function keepsATextThatATrimByWordsKeepsWhole(): void
    {
        $placeholder = null;
        $trimmed = self::insideACall(
            '((zminna source=a /))',
            static function (string $placed) use (&$placeholder): string {
                $placeholder = $placed;

                return wp_trim_words('x ' . $placed, 7, substr($placed, 5));
            },
        );

        self::assertIsString($placeholder);
        self::assertSame('x ' . $placeholder, $trimmed);
    }

    /**
     * `wp_trim_words()` keeps the start of the original text:
     * a text that starts otherwise comes from another callback
     */
    #[Test]
    public function keepsATrimmedTextThatTheOriginalDoesNotBegin(): void
    {
        $trimmed = self::insideACall(
            '((zminna source=a /))',
            static fn(string $cut): mixed => self::characterCounted(
                static fn(): mixed => apply_filters(
                    'wp_trim_words',
                    'other',
                    5,
                    '...',
                    'x ' . $cut,
                ),
            ),
        );

        self::assertSame('other', $trimmed);
    }

    /**
     * the number of characters, what the trim appends, the end of the text
     * that it makes, and whether the call has the original text
     *
     * @return iterable<string, array{mixed, mixed, string, bool}>
     */
    public static function argumentsOfAnotherType(): iterable
    {
        yield 'number of characters as text' => ['5', '...', '...', true];
        yield 'number to append' => [5, 7, '7', true];
        yield 'no original text' => [5, '...', '...', false];
    }

    /**
     * other code may apply the filter with an argument of another type
     * than `wp_trim_words()` gives it: the text stays as that code gave it,
     * though it ends as a trim that cut the placeholder would end it
     */
    #[Test]
    #[DataProvider('argumentsOfAnotherType')]
    public function keepsTheTextOfACallWithAnArgumentOfAnotherType(
        mixed $characterCount,
        mixed $more,
        string $end,
        bool $hasOriginalText,
    ): void {
        $text = null;
        $trimmed = self::insideACall(
            '((zminna source=a /))',
            static function (string $cut) use (
                $characterCount,
                $more,
                $end,
                $hasOriginalText,
                &$text,
            ): mixed {
                $text = 'x ' . substr($cut, 0, 3) . $end;

                return self::characterCounted(
                    static fn(): mixed => apply_filters(
                        'wp_trim_words',
                        $text,
                        $characterCount,
                        $more,
                        $hasOriginalText ? 'x ' . $cut : null,
                    ),
                );
            },
        );

        self::assertIsString($text);
        self::assertSame($text, $trimmed);
    }

    /**
     * what the callback gives for the text with its tags set aside,
     * inside the call of the filter that set them aside,
     * as where a callback of `the_content` trims a text
     *
     * @param \Closure(string): mixed $callback
     */
    private static function insideACall(
        string $text,
        \Closure $callback,
    ): mixed {
        self::addDisplayFilter(self::trimmedReplacer(), 'test_call');
        $given = null;
        add_filter(
            'test_call',
            static function (string $placed) use ($callback, &$given): string {
                $given = $callback($placed);

                return $placed;
            },
        );
        apply_filters('test_call', $text);

        return $given;
    }

    /**
     * a replacer with the callback
     * that drops the placeholders where a trim cuts them
     */
    private static function trimmedReplacer(): Replacer
    {
        (new WordTrimmingCallbacks(new DropCutPlaceholder(
            self::placeholders(),
            new WordPressWordTrimming(),
        )))->addHooks();

        return self::replacer(self::reader());
    }
}
