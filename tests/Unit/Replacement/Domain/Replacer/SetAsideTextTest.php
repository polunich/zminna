<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Replacement\Domain\Replacer;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Placeholder\Application\Placeholders;
use Polunich\Zminna\Placeholder\Domain\Meaning;
use Polunich\Zminna\Placeholder\Domain\SiteTag;
use Polunich\Zminna\Replacement\Domain\Replacer\Insertion;
use Polunich\Zminna\Replacement\Domain\Replacer\SetAsideText;
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Replacement\Domain\TextSink;
use Polunich\Zminna\Tag\Domain\Scanner\Scanner;
use Polunich\Zminna\Tests\Unit\Placeholder\Application\SigningKeyStub;
use Polunich\Zminna\Tests\Unit\Shared\Application\RuntimeCacheStub;

final class SetAsideTextTest extends TestCase
{
    private const TAG = '((zminna source=a /))';

    private const OPENING_TAG = '((zminna source=b))';

    private const OTHER_OPENING_TAG = '((zminna source=c))';

    private const CLOSING_TAG = '((/zminna))';

    /**
     * as a placeholder that an excerpt cut
     */
    private const UNREADABLE = 'ZmInNa0123456789';

    #[Test]
    public function putsAValueInPlaceOfEachPlaceholder(): void
    {
        $tag = self::value(self::TAG);

        self::assertSame('a 1 b 1 c', self::setAside("a {$tag} b {$tag} c")
            ->withInsertions([$tag => self::insertion('1')])->text);
    }

    #[Test]
    public function doesNotSearchAValueForPlaceholders(): void
    {
        $tag = self::value(self::TAG);

        self::assertSame($tag, self::setAside($tag, TextKind::PlainText)
            ->withInsertions([$tag => self::insertion($tag)])->text);
    }

    #[Test]
    public function putsNothingInPlaceOfAPlaceholderThatStandsForNothing(): void
    {
        $nothing = self::placeholders()->of(Meaning::nothing());

        self::assertSame(
            'a  b',
            self::setAside("a {$nothing} b")->withInsertions([])->text,
        );
    }

    /**
     * what a placeholder in no text sink stood for is seen by no reader,
     * and a string that nobody can read may be a text of the author
     */
    #[Test]
    public function keepsAnUnreadableStringWhereNoReaderSeesIt(): void
    {
        $tag = self::value(self::TAG);
        $text = "{$tag} " . self::UNREADABLE . '. ' . self::UNREADABLE;

        $setAside = new SetAsideText(
            $text,
            TextKind::Html,
            self::placeholders()->in($text),
            [2 => TextSink::inText(0, 0)],
        );

        self::assertSame(
            ' ' . self::UNREADABLE . '. ',
            $setAside->withInsertions([])->text,
        );
        self::assertSame(
            self::TAG . ' ' . self::UNREADABLE . '. ',
            $setAside->withTags()->text,
        );
    }

    /**
     * nothing tells then what the text around a placeholder makes
     * once the placeholder is gone, as a tag of HTML here
     */
    #[Test]
    public function keepsEveryPlaceholderWhereNothingTellsTheTextSinks(): void
    {
        $tag = self::value(self::TAG);
        $nothing = self::placeholders()->of(Meaning::nothing());
        $text = "<{$tag}script> <{$nothing}b> " . self::UNREADABLE;

        $setAside = new SetAsideText(
            $text,
            TextKind::Html,
            self::placeholders()->in($text),
            null,
        );

        self::assertSame(
            $text,
            $setAside->withInsertions([$tag => self::insertion('1')])->text,
        );
        self::assertSame(
            '<' . self::TAG . "script> <{$nothing}b> " . self::UNREADABLE,
            $setAside->withTags()->text,
        );
    }

    #[Test]
    public function readsNoTagWhereNothingTellsTheTextSinks(): void
    {
        $text = self::value(self::TAG)
            . self::fallbackStart(self::OPENING_TAG) . 'x' . self::fallbackEnd();

        $setAside = new SetAsideText(
            $text,
            TextKind::Html,
            self::placeholders()->in($text),
            null,
        );

        self::assertSame([], $setAside->shownTags());
        self::assertSame([], $setAside->fallbackTags());
    }

    #[Test]
    public function keepsEveryPlaceholderOnceItsTextSinksAreUnknown(): void
    {
        $tag = self::value(self::TAG);
        $setAside = self::setAside("<{$tag}script>");

        self::assertSame(
            "<{$tag}script>",
            $setAside->withUnknownSinks()
                ->withInsertions([$tag => self::insertion('')])->text,
        );
    }

    #[Test]
    public function encodesAValueForTheTextSinkWhereItStands(): void
    {
        $tag = self::value(self::TAG);
        $text = "{$tag} {$tag} {$tag} {$tag}";
        $setAside = new SetAsideText(
            $text,
            TextKind::Html,
            self::placeholders()->in($text),
            [
                TextSink::inText(0, 0),
                TextSink::inBlockDelimiter(1),
                TextSink::inInteractivityContext(
                    2,
                    'data-wp-context',
                    "$['alt']",
                ),
                TextSink::inPlainText(),
            ],
        );

        self::assertSame('html block script plain', $setAside->withInsertions([
            $tag => new Insertion('plain', 'html', 'block', 'script'),
        ])->text);
    }

    #[Test]
    public function makesNothingButTextOfAValueInHtmlAlone(): void
    {
        $tag = self::value(self::TAG);
        $insertions = [$tag => self::insertion('gallery')];

        self::assertSame(
            '&#x5B;gallery]',
            self::setAside("[{$tag}]")->withInsertions($insertions)->text,
        );
        self::assertSame(
            '[gallery]',
            self::setAside("[{$tag}]", TextKind::PlainText)
                ->withInsertions($insertions)->text,
        );
    }

    #[Test]
    public function givesTheTagsWhoseValuesAReaderSees(): void
    {
        $shown = self::value(self::TAG);
        $hidden = self::value('((zminna source=hidden /))');
        $opening = self::fallbackStart(self::OPENING_TAG);
        $text = "{$hidden} {$shown} {$opening} {$shown}";
        $sink = TextSink::inText(0, 0);

        $tags = (new SetAsideText(
            $text,
            TextKind::Html,
            self::placeholders()->in($text),
            [1 => $sink, 2 => $sink, 3 => $sink],
        ))->shownTags();

        self::assertSame([$shown], array_keys($tags));
        self::assertSame('a', $tags[$shown]->tag->source());
    }

    #[Test]
    public function givesTheTagsThatAFallbackFollows(): void
    {
        $opening = self::fallbackStart(self::OPENING_TAG);
        $unclosed = self::fallbackStart(self::OTHER_OPENING_TAG);
        $closing = self::fallbackEnd();

        self::assertSame(
            [$opening],
            array_keys(self::setAside(
                "{$unclosed} {$opening}none{$closing}",
            )->fallbackTags()),
        );
    }

    #[Test]
    public function putsAValueInPlaceOfItsTagAndOfTheFallback(): void
    {
        $opening = self::fallbackStart(self::OPENING_TAG);
        $tag = self::value(self::TAG);
        $closing = self::fallbackEnd();
        $text = self::setAside("a {$opening}no {$tag}{$closing} b {$tag}")
            ->withoutHiddenFallbacks([$opening => '1']);

        self::assertSame([$opening, $tag], array_keys($text->shownTags()));
        self::assertSame('a 1 b 2', $text->withInsertions([
            $opening => self::insertion('1'),
            $tag => self::insertion('2'),
        ])->text);
    }

    #[Test]
    public function showsTheFallbackOfATagWithoutAValue(): void
    {
        $opening = self::fallbackStart(self::OPENING_TAG);
        $tag = self::value(self::TAG);
        $closing = self::fallbackEnd();
        $text = self::setAside("a {$opening}no {$tag}{$closing} b")
            ->withoutHiddenFallbacks([]);

        self::assertSame([$tag], array_keys($text->shownTags()));
        self::assertSame(
            'a no 2 b',
            $text->withInsertions([$tag => self::insertion('2')])->text,
        );
    }

    /**
     * @return iterable<string, array{bool, bool, string}>
     */
    public static function nestedFallbacks(): iterable
    {
        yield 'both show' => [false, false, 'a b c d e'];
        yield 'the inner one is hidden' => [false, true, 'a b 2 d e'];
        yield 'the outer one is hidden' => [true, false, 'a 1 e'];
        yield 'both are hidden' => [true, true, 'a 1 e'];
    }

    #[Test]
    #[DataProvider('nestedFallbacks')]
    public function hidesAFallbackWithEveryPlaceholderInIt(
        bool $hidesOuter,
        bool $hidesInner,
        string $shown,
    ): void {
        $outer = self::fallbackStart(self::OPENING_TAG);
        $inner = self::fallbackStart(self::OTHER_OPENING_TAG);
        $closing = self::fallbackEnd();
        $hidingTags = array_filter(
            [$outer => $hidesOuter, $inner => $hidesInner],
        );

        self::assertSame(
            $shown,
            self::setAside(
                "a {$outer}b {$inner}c{$closing} d{$closing} e",
            )->withoutHiddenFallbacks($hidingTags)->withInsertions([
                $outer => self::insertion('1'),
                $inner => self::insertion('2'),
            ])->text,
        );
    }

    /**
     * the text of an excerpt may lose the end of a fallback:
     * the tag then stands for nothing, and the text after it stays
     */
    #[Test]
    public function keepsTheTextAfterAFallbackWithoutAnEnd(): void
    {
        $opening = self::fallbackStart(self::OPENING_TAG);

        self::assertSame('a b', self::setAside("a {$opening}b")
            ->withoutHiddenFallbacks([$opening => '1'])
            ->withInsertions([$opening => self::insertion('1')])->text);
    }

    #[Test]
    public function putsEachTagInPlaceOfItsPlaceholder(): void
    {
        $text = 'a [' . self::value(self::TAG) . '] '
            . self::fallbackStart(self::OPENING_TAG) . 'none'
            . self::fallbackEnd();

        self::assertSame(
            'a [' . self::TAG . '] ' . self::OPENING_TAG . 'none'
                . self::CLOSING_TAG,
            self::setAside($text)->withTags()->text,
        );
    }

    /**
     * a tag that comes back is the text of its author,
     * whatever it makes with the text around it,
     * and what stood for nothing joins the text around it as an insertion
     */
    #[Test]
    public function makesNoReferenceOfATagThatComesBack(): void
    {
        $tag = self::value(self::TAG);
        $nothing = self::placeholders()->of(Meaning::nothing());

        self::assertSame(
            '<p' . self::TAG . '> &#x5B;gallery]',
            self::setAside("<p{$tag}> [gal{$nothing}lery]")->withTags()->text,
        );
    }

    #[Test]
    public function limitsTheBytesThatCopiesOfAValueAdd(): void
    {
        $tag = self::value(self::TAG);
        $insertions = [$tag => self::insertion(str_repeat('a', 400_000))];

        $limited = self::setAside(str_repeat($tag, 5))
            ->withLimitedCopies($insertions);

        self::assertSame(
            1_200_000,
            strlen($limited->withInsertions($insertions)->text),
        );
    }

    /**
     * the bytes that the copies of every value add count together,
     * and a value that the text holds for the first time always shows
     */
    #[Test]
    public function showsTheFirstCopyOfEachValuePastTheLimit(): void
    {
        $first = self::value(self::TAG);
        $second = self::value('((zminna source=b /))');
        $third = self::value('((zminna source=c /))');
        $insertions = [
            $first => self::insertion(str_repeat('a', 1_000_000)),
            $second => self::insertion(str_repeat('b', 700_000)),
            $third => self::insertion('c'),
        ];

        $limited = self::setAside(
            $first . $first . $second . $second . $third . $third,
        )->withLimitedCopies($insertions);

        self::assertSame(
            str_repeat('a', 2_000_000) . str_repeat('b', 700_000) . 'c',
            $limited->withInsertions($insertions)->text,
        );
    }

    #[Test]
    public function keepsTheCopiesOfAValueWithinTheLimit(): void
    {
        $tag = self::value(self::TAG);
        $text = self::setAside(str_repeat($tag, 11));

        self::assertSame(
            $text,
            $text->withLimitedCopies([
                $tag => self::insertion(str_repeat('a', 100_000)),
            ]),
        );
    }

    private static function setAside(
        string $text,
        TextKind $textKind = TextKind::Html,
    ): SetAsideText {
        $occurrences = self::placeholders()->in($text);

        return new SetAsideText(
            $text,
            $textKind,
            $occurrences,
            array_fill(
                0,
                count($occurrences->placeholders),
                $textKind === TextKind::Html
                    ? TextSink::inText(0, 0)
                    : TextSink::inPlainText(),
            ),
        );
    }

    private static function insertion(string $value): Insertion
    {
        return new Insertion($value, $value, $value, $value);
    }

    private static function value(string $tagText): string
    {
        return self::placeholders()->of(
            Meaning::value(self::siteTag($tagText)),
        );
    }

    private static function fallbackStart(string $tagText): string
    {
        return self::placeholders()->of(
            Meaning::fallbackStart(self::siteTag($tagText)),
        );
    }

    private static function fallbackEnd(): string
    {
        return self::placeholders()->of(
            Meaning::fallbackEnd(self::CLOSING_TAG),
        );
    }

    private static function siteTag(string $tagText): SiteTag
    {
        return new SiteTag((new Scanner())->tags($tagText)[0], 1);
    }

    private static function placeholders(): Placeholders
    {
        return new Placeholders(
            new SigningKeyStub(),
            new RuntimeCacheStub(),
        );
    }
}
