<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Replacement\Infrastructure;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Replacement\Application\Trimming\CutText;
use Polunich\Zminna\Replacement\Infrastructure\WordPressWordTrimming;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;
use Polunich\Zminna\Tests\Unit\Replacement\Application\Trimming\WordTrimmingCases;

final class WordPressWordTrimmingTest extends WordPressTestCase
{
    #[Test]
    #[DataProviderExternal(WordTrimmingCases::class, 'cutTexts')]
    public function cutsATextAfterTheNumberOfCharacters(
        string $text,
        int $characterCount,
        string $kept,
        string $dropped,
    ): void {
        $cutText = (new WordPressWordTrimming())
            ->cutText($text, $characterCount);

        self::assertEquals(new CutText($kept, $dropped), $cutText);
    }

    #[Test]
    #[DataProviderExternal(WordTrimmingCases::class, 'wholeTexts')]
    public function cutsNoTextThatTheNumberOfCharactersHolds(
        string $text,
        int $characterCount,
    ): void {
        $cutText = (new WordPressWordTrimming())
            ->cutText($text, $characterCount);

        self::assertNull($cutText);
    }

    /**
     * a text and a number of characters that WordPress cuts it after
     *
     * @return iterable<string, array{string, int}>
     */
    public static function textsThatWordPressCuts(): iterable
    {
        yield 'content of a style' => ['<style>p{}</style>abc def', 2];
        yield 'content of a script' => ['<script>x()</script>abc def', 2];
        yield 'line break between elements' => ["<p>ab</p>\n<p>cd</p>", 3];
        yield 'characters of several bytes' => ["\u{e9}t\u{e9} chaud", 2];
        yield 'no character kept' => ['abc', 0];
        yield 'one below zero' => ['abcd', -1];
        yield 'two below zero' => ['abcd', -2];
    }

    /**
     * `wp_trim_words()` offers no step of its work by itself,
     * so the cut repeats its steps: a change of them shows here
     */
    #[Test]
    #[DataProvider('textsThatWordPressCuts')]
    public function keepsWhatWordPressKeepsOfATextThatItCuts(
        string $text,
        int $characterCount,
    ): void {
        $cutText = (new WordPressWordTrimming())
            ->cutText($text, $characterCount);

        self::assertNotNull($cutText);
        self::assertSame(
            self::trimmedToCharacters($text, $characterCount, '[more]'),
            $cutText->kept . '[more]',
        );
    }

    /**
     * a text and a number of characters that WordPress keeps it whole at
     *
     * @return iterable<string, array{string, int}>
     */
    public static function textsThatWordPressKeepsWhole(): iterable
    {
        yield 'as many characters as the number' => ['abc', 3];
        yield 'content of a style beside them' => [
            '<style>p{}</style>abc',
            3,
        ];
        yield 'empty text' => ['', 0];
    }

    #[Test]
    #[DataProvider('textsThatWordPressKeepsWhole')]
    public function cutsNoTextThatWordPressKeepsWhole(
        string $text,
        int $characterCount,
    ): void {
        $cutText = (new WordPressWordTrimming())
            ->cutText($text, $characterCount);

        self::assertNull($cutText);
        self::assertStringEndsNotWith(
            '[more]',
            self::trimmedToCharacters($text, $characterCount, '[more]'),
        );
    }
}
