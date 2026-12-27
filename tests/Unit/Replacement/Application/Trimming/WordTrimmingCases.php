<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Replacement\Application\Trimming;

/**
 * the cuts that every `WordTrimming` makes alike:
 * that of WordPress, and the one that stands in for it in a unit test
 */
final class WordTrimmingCases
{
    /**
     * a text, a number of characters, and what a trim to it
     * keeps and drops of the text without its tags and its runs of whitespace.
     * WordPress counts a number below zero from the end of the text,
     * but `-1` keeps nothing
     *
     * @return iterable<string, array{string, int, string, string}>
     */
    public static function cutTexts(): iterable
    {
        yield 'cut inside a word' => ['abc def', 2, 'ab', 'c def'];
        yield 'cut after a space' => ['abc def', 4, 'abc ', 'def'];
        yield 'characters of several bytes' => [
            "\u{e9}t\u{e9} chaud",
            3,
            "\u{e9}t\u{e9}",
            ' chaud',
        ];
        yield 'tags' => ['<b>abc</b> <i>def</i>', 4, 'abc ', 'def'];
        yield 'runs of whitespace' => ["  ab \n\t cd  ", 3, 'ab ', 'cd'];
        yield 'no character kept' => ['abc', 0, '', 'abc'];
        yield 'one below zero' => ['abcd', -1, '', 'abcd'];
        yield 'two below zero' => ['abcd', -2, 'ab', 'cd'];
    }

    /**
     * a text and a number of characters that holds it whole
     *
     * @return iterable<string, array{string, int}>
     */
    public static function wholeTexts(): iterable
    {
        yield 'as many characters as the number' => ['abc', 3];
        yield 'fewer characters' => ['abc def', 10];
        yield 'tags and whitespace beside them' => [' <b>abc</b>  ', 3];
        yield 'empty text' => ['', 0];
    }
}
