<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Placeholder\Application;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Placeholder\Application\Placeholders;
use Polunich\Zminna\Placeholder\Domain\Meaning;
use Polunich\Zminna\Placeholder\Domain\Placeholder;
use Polunich\Zminna\Placeholder\Domain\SiteTag;
use Polunich\Zminna\Tag\Domain\Scanner\Scanner;
use Polunich\Zminna\Tests\Unit\Shared\Application\RuntimeCacheStub;

final class PlaceholdersTest extends TestCase
{
    private const TAG = '((zminna source=post field=title id=5 /))';

    /**
     * the length of the prefix and of the 11 digits of the signature
     */
    private const HEAD_LENGTH = 17;

    /**
     * @return iterable<string, array{Meaning}>
     */
    public static function meanings(): iterable
    {
        yield 'a value' => [self::value(self::TAG)];
        yield 'a value of another site' => [self::value(self::TAG, 62)];
        yield 'the start of a fallback' => [Meaning::fallbackStart(
            new SiteTag((new Scanner())->tags('((zminna source=a))')[0], 1),
        )];
        yield 'the end of a fallback' => [Meaning::fallbackEnd('((/zminna))')];
        yield 'nothing' => [Meaning::nothing()];
    }

    /**
     * another object of the same key stands for a later request.
     * what it reads holds the tag with its arguments sorted by their names
     */
    #[Test]
    #[DataProvider('meanings')]
    public function readsInALaterRequestWhatItWrote(Meaning $meaning): void
    {
        $text = self::placeholders()->of($meaning);

        $found = self::placeholders()->in($text)->placeholders;

        self::assertCount(1, $found);
        self::assertSame($text, $found[0]->text);
        self::assertEquals($meaning, $found[0]->meaning);
    }

    #[Test]
    public function givesTheTagAsItsAuthorWroteItInTheSameRequest(): void
    {
        $tagText = '((zminna  id=5   source=post field=title/))';
        $placeholders = self::placeholders();
        $text = $placeholders->of(self::value($tagText));

        self::assertSame(
            $tagText,
            $placeholders->in($text)->placeholders[0]->meaning->tagText(),
        );
    }

    #[Test]
    public function writesOneTagAlikeInEachRequest(): void
    {
        self::assertSame(
            self::placeholders()->of(self::value(self::TAG)),
            self::placeholders()->of(self::value(self::TAG)),
        );
    }

    /**
     * @return iterable<string, array{Meaning, int, string}>
     */
    public static function placeholdersOfTheKey(): iterable
    {
        yield 'a tag, as long as its code needs' => [
            self::value(self::TAG),
            0,
            'ZmInNam0ULEeT8kBcNfM1VlAyG2RFdZ',
        ];
        yield 'a tag, as long as the tag' => [
            self::value(self::TAG),
            strlen(self::TAG),
            'ZmInNaxuTeEiNJMisNfM1VlAyG2RFd0000000000Z',
        ];
        yield 'a closing tag' => [
            Meaning::fallbackEnd('((/zminna))'),
            0,
            'ZmInNalv1T4uzO8h92Z',
        ];
    }

    /**
     * a text that code keeps holds such a placeholder,
     * and a later request has to read it: with the key of the stub,
     * the signature is the HMAC-SHA-512 of the identifier of the encoding,
     * the digits and the code, separated by spaces.
     * another text here means that sites lose the values of their kept texts
     * until these are made again
     */
    #[Test]
    #[DataProvider('placeholdersOfTheKey')]
    public function writesAMeaningAsThePlaceholderThatKeptTextsHold(
        Meaning $meaning,
        int $length,
        string $text,
    ): void {
        self::assertSame($text, self::placeholders()->of($meaning, $length));
        self::assertEquals(
            $meaning,
            self::placeholders()->in($text)->placeholders[0]->meaning,
        );
    }

    #[Test]
    public function writesEachTagAndSiteInItsOwnWay(): void
    {
        $placeholders = self::placeholders();

        self::assertCount(3, array_unique([
            $placeholders->of(self::value(self::TAG)),
            $placeholders->of(self::value(self::TAG, 2)),
            $placeholders->of(
                self::value('((zminna source=post id=6 field=title /))'),
            ),
        ]));
    }

    #[Test]
    public function writesAPlaceholderAsLongAsThePartOfTheTextItReplaces(): void
    {
        $placeholders = self::placeholders();

        foreach ([strlen(self::TAG), 100, 5_000] as $length) {
            $text = $placeholders->of(self::value(self::TAG), $length);

            self::assertSame($length, strlen($text));
            self::assertCount(1, self::placeholders()->tags($text));
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function longIds(): iterable
    {
        yield 'small letters and digits' => ['1429989f-e8ac-4eff-bc8f'];
        yield 'letters of both cases and digits' => ['1BxiMVs0XRA5nFMdKvBdB'];
    }

    /**
     * a block may keep a serialized text in an attribute:
     * PHP does not unserialize one whose length has changed
     */
    #[Test]
    #[DataProvider('longIds')]
    public function fitsATagWithALongIdWhereTheTagStood(string $part): void
    {
        $id = substr(str_repeat($part, 20), 0, 150);
        $tagText = "((zminna source=a/b id={$id} field=title /))";
        $length = strlen($tagText);

        self::assertSame(
            $length,
            strlen(self::placeholders()->of(self::value($tagText), $length)),
        );
    }

    #[Test]
    public function fitsATagWithACodeInCapitalsWhereTheTagStood(): void
    {
        $tagText = '((zminna source=shop/price sku=ABC-RTZBHWNV12 /))';
        $length = strlen($tagText);

        self::assertSame($length, strlen(
            self::placeholders()->of(self::value($tagText, 7), $length),
        ));
    }

    /**
     * a name of an argument that no built-in source has is spelled out,
     * so that a short tag leaves the least room for its placeholder
     */
    #[Test]
    public function fitsAShortTagWithNamesOfItsOwnWhereTheTagStood(): void
    {
        $tagText = '((zminna source=shop/pet kind=cat size=12 /))';
        $length = strlen($tagText);

        self::assertSame($length, strlen(
            self::placeholders()->of(self::value($tagText, 7), $length),
        ));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function tagsWithWords(): iterable
    {
        yield 'the pattern of a date' => [
            '((zminna source=post id=5 field=date format=date'
                . ' format_pattern=l, j F Y H:i /))',
        ];
        yield 'the name of a city' => ['((zminna source=a/b city=New York /))'];
        yield 'words that start with capitals' => [
            '((zminna source=a/b city=The Royal Botanic Garden Edinburgh /))',
        ];
        yield 'words with a letter of Latin outside ASCII' => [
            "((zminna source=a/b name=Universit\u{00E9} de Strasbourg /))",
        ];
        yield 'words with a letter of another window of Latin' => [
            "((zminna source=a/b name=\u{017B}elazowa Wola /))",
        ];
        yield 'letters outside ASCII' => [
            "((zminna source=a/b city=\u{041A}\u{0438}\u{0457}\u{0432} /))",
        ];
        yield 'ideographs' => [
            "((zminna source=a/b city=\u{6771}\u{4EAC}\u{90FD} /))",
        ];
    }

    #[Test]
    #[DataProvider('tagsWithWords')]
    public function fitsATagWithWordsWhereTheTagStood(string $tagText): void
    {
        $length = strlen($tagText);

        self::assertSame(
            $length,
            strlen(self::placeholders()->of(self::value($tagText), $length)),
        );
    }

    #[Test]
    public function writesALongerPlaceholderWhereTheMeaningDoesNotFit(): void
    {
        $text = self::placeholders()->of(self::value(self::TAG), 3);

        self::assertGreaterThan(3, strlen($text));
        self::assertCount(1, self::placeholders()->tags($text));
    }

    /**
     * code that highlights or replaces words would change
     * a placeholder that holds a word of its tag
     */
    #[Test]
    public function writesNoWordOfTheTag(): void
    {
        $tagText = '((zminna source=petstore/pet id=pet field=name /))';
        $text = self::placeholders()->of(self::value($tagText), 60);

        foreach (['petstore', 'pet', 'name'] as $word) {
            self::assertStringNotContainsStringIgnoringCase($word, $text);
        }
    }

    #[Test]
    public function writesLettersAndDigitsAlone(): void
    {
        self::assertMatchesRegularExpression(
            '/\AZmInNa[0-9A-VXYa-z]+Z\z/',
            self::placeholders()->of(self::value(self::TAG), 300),
        );
    }

    /**
     * @return iterable<string, array{\Closure(string): string}>
     */
    public static function changes(): iterable
    {
        yield 'its end is cut' => [
            static fn(string $text): string => substr($text, 0, -1),
        ];
        yield 'its end is a digit' => [
            static fn(string $text): string => substr($text, 0, -1) . '0',
        ];
        yield 'all but its prefix is cut' => [
            static fn(string $text): string
                => substr($text, 0, strlen(Placeholder::PREFIX)),
        ];
        yield 'a digit of its signature is another one' => [
            static fn(string $text): string => self::withOtherDigit($text, 8),
        ];
        yield 'the last digit of its code is another one' => [
            static fn(string $text): string
                => self::withOtherDigit($text, strlen($text) - 2),
        ];
        yield 'a digit is gone' => [
            static fn(string $text): string => substr_replace($text, '', 20, 1),
        ];
        yield 'its code is gone' => [
            static fn(string $text): string
                => substr($text, 0, self::HEAD_LENGTH) . 'Z',
        ];
        yield 'its letters are small' => [strtolower(...)];
        yield 'its letters are capitals' => [strtoupper(...)];
        yield 'its first letter is small' => [lcfirst(...)];
        yield 'its first letter alone is a capital' => [
            static fn(string $text): string => ucfirst(strtolower($text)),
        ];
        yield 'its letters are capitals and its code is cut' => [
            static fn(string $text): string
                => strtoupper(substr($text, 0, self::HEAD_LENGTH + 8)),
        ];
        yield 'its letters are small and all its code is cut' => [
            static fn(string $text): string
                => strtolower(substr($text, 0, self::HEAD_LENGTH)),
        ];
    }

    /**
     * @param \Closure(string): string $change
     */
    #[Test]
    #[DataProvider('changes')]
    public function readsNothingInAPlaceholderThatOtherCodeChanged(
        \Closure $change,
    ): void {
        $placeholders = self::placeholders();
        $text = $change($placeholders->of(self::value(self::TAG)));

        $found = $placeholders->in("a {$text} b");

        self::assertSame([2], $found->starts);
        self::assertSame([2 + strlen($text)], $found->ends);
        self::assertFalse($found->placeholders[0]->isReadable());
        self::assertSame([], $placeholders->tags($text));
    }

    #[Test]
    public function readsNothingThatAnotherSiteSigned(): void
    {
        $text = (new Placeholders(
            new SigningKeyStub('another key'),
            new RuntimeCacheStub(),
        ))->of(self::value(self::TAG));

        self::assertSame([], self::placeholders()->tags($text));
        self::assertCount(1, self::placeholders()->in($text)->placeholders);
    }

    #[Test]
    public function findsNothingUntilTheKeyOfTheSiteIsAvailable(): void
    {
        $signingKey = new SigningKeyStub();
        $placeholders = new Placeholders(
            $signingKey,
            new RuntimeCacheStub(),
        );
        $text = self::placeholders()->of(self::value(self::TAG));

        $signingKey->isAvailable = false;

        self::assertFalse($placeholders->areAvailable());
        self::assertTrue($placeholders->mayBeIn($text));
        self::assertSame([], $placeholders->in($text)->placeholders);
        self::assertSame([], $placeholders->tags($text));

        $signingKey->isAvailable = true;

        self::assertTrue($placeholders->areAvailable());
        self::assertCount(1, $placeholders->tags($text));
    }

    #[Test]
    public function findsPlaceholdersThatStandSideBySide(): void
    {
        $placeholders = self::placeholders();
        $first = $placeholders->of(self::value(self::TAG));
        $second = $placeholders->of(Meaning::nothing());

        $found = $placeholders->in($first . $second . $first);

        self::assertSame(
            [$first, $second, $first],
            array_column($found->placeholders, 'text'),
        );
        self::assertSame(
            [strlen($first), strlen($first . $second)],
            array_slice($found->starts, 1),
        );
    }

    /**
     * an excerpt may cut one placeholder right before another one
     */
    #[Test]
    public function findsAPlaceholderRightAfterACutOne(): void
    {
        $placeholders = self::placeholders();
        $text = $placeholders->of(self::value(self::TAG));

        $found = $placeholders->in(substr($text, 0, 15) . $text);

        self::assertSame([0, 15], $found->starts);
        self::assertSame(
            [false, true],
            [
                $found->placeholders[0]->isReadable(),
                $found->placeholders[1]->isReadable(),
            ],
        );
    }

    /**
     * an excerpt may cut one placeholder right before another one,
     * and other code may bring both to another case
     */
    #[Test]
    public function findsACopyInAnotherCaseRightAfterACutOne(): void
    {
        $placeholders = self::placeholders();
        $first = $placeholders->of(self::value(self::TAG));
        $second = $placeholders->of(Meaning::nothing());
        $cutLength = strlen($first) - strlen(Placeholder::END);

        $found = $placeholders->in(
            strtoupper(substr($first, 0, $cutLength) . $second),
        );

        self::assertSame([0, $cutLength], $found->starts);
        self::assertSame(
            [$cutLength, $cutLength + strlen($second)],
            $found->ends,
        );
    }

    #[Test]
    public function findsACopyInAnotherCaseBetweenWholePlaceholders(): void
    {
        $placeholders = self::placeholders();
        $text = $placeholders->of(self::value(self::TAG));
        $length = strlen($text);

        $found = $placeholders->in($text . strtolower($text) . $text);

        self::assertSame([0, $length, 2 * $length], $found->starts);
        self::assertSame([$length, 2 * $length, 3 * $length], $found->ends);
        self::assertSame(
            [true, false, true],
            array_map(
                static fn(Placeholder $placeholder): bool
                    => $placeholder->isReadable(),
                $found->placeholders,
            ),
        );
    }

    /**
     * the small letters of the copy are digits
     * of the placeholder before it
     */
    #[Test]
    public function takesACopyInSmallLettersForTheDigitsOfACutPlaceholder(): void
    {
        $placeholders = self::placeholders();
        $text = $placeholders->of(self::value(self::TAG));

        $found = $placeholders->in(substr($text, 0, 9) . strtolower($text));

        self::assertSame([0], $found->starts);
        self::assertSame([9 + strlen($text)], $found->ends);
        self::assertFalse($found->placeholders[0]->isReadable());
    }

    /**
     * the request has met a copy in another case of one placeholder
     * before it writes the other one
     */
    #[Test]
    public function findsACopyInAnotherCaseOfAPlaceholderWrittenLater(): void
    {
        $placeholders = self::placeholders();
        $placeholders->in(strtoupper($placeholders->of(Meaning::nothing())));
        $text = strtoupper($placeholders->of(self::value(self::TAG)));

        $found = $placeholders->in($text);

        self::assertSame([0], $found->starts);
        self::assertSame([strlen($text)], $found->ends);
    }

    /**
     * another object of the same key stands for a later request.
     * it reads the whole placeholder of the text,
     * and so knows the one in another case that stands before it
     */
    #[Test]
    public function findsACopyInAnotherCaseBeforeTheWholePlaceholder(): void
    {
        $text = self::placeholders()->of(self::value(self::TAG));
        $length = strlen($text);

        $found = self::placeholders()->in(strtoupper($text) . ' ' . $text);

        self::assertSame([0, $length + 1], $found->starts);
        self::assertSame([$length, 2 * $length + 1], $found->ends);
        self::assertSame(
            [false, true],
            [
                $found->placeholders[0]->isReadable(),
                $found->placeholders[1]->isReadable(),
            ],
        );
    }

    /**
     * another object of the same key stands for a later request,
     * which knows another placeholder and has not met this one:
     * nothing tells the string from a word of an author there
     */
    #[Test]
    public function findsNoCopyInAnotherCaseOfAPlaceholderItHasNotMet(): void
    {
        $text = strtoupper(self::placeholders()->of(self::value(self::TAG)));
        $later = self::placeholders();
        $later->of(Meaning::nothing());

        self::assertFalse($later->mayBeIn($text));
        self::assertSame([], $later->in("a {$text} b")->placeholders);
    }

    /**
     * without its whole signature nothing tells the string from a word
     */
    #[Test]
    public function findsNoCopyInAnotherCaseThatIsCutInsideItsSignature(): void
    {
        $placeholders = self::placeholders();
        $text = $placeholders->of(self::value(self::TAG));
        $cut = strtoupper(substr($text, 0, self::HEAD_LENGTH - 1));

        self::assertFalse($placeholders->mayBeIn($cut));
        self::assertSame([], $placeholders->in("a {$cut} b")->placeholders);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function texts(): iterable
    {
        yield 'nothing' => [''];
        yield 'the word zminna in each case' => [
            'zminna, Zminna, ZMINNA and zminnas',
        ];
        yield 'a word that starts as zminna, with numerals' => ['zminna2024'];
        yield 'a long word that starts as zminna, without numerals' => [
            'zminnavalueannouncements',
        ];
        yield 'a long word in capitals, with numerals' => [
            'ZMINNA2026BLACKFRIDAY',
        ];
        yield 'a hashtag, with numerals' => ['#Zminna2026Conference'];
        yield 'the name of a file, with numerals' => [
            'zminna20261224release.zip',
        ];
        yield 'a tag' => [self::TAG];
    }

    /**
     * the request knows a placeholder, as one that shows a tag does
     */
    #[Test]
    #[DataProvider('texts')]
    public function findsNoPlaceholderInOrdinaryText(string $text): void
    {
        $placeholders = self::placeholders();
        $placeholders->of(self::value(self::TAG));

        self::assertFalse($placeholders->mayBeIn($text));
        self::assertSame([], $placeholders->in($text)->placeholders);
    }

    #[Test]
    public function tellsThatATextMayHoldAPlaceholder(): void
    {
        $placeholders = self::placeholders();
        $text = $placeholders->of(self::value(self::TAG));

        self::assertTrue($placeholders->mayBeIn("a{$text}b"));
        self::assertTrue($placeholders->mayBeIn(substr($text, 0, 9)));
        self::assertTrue($placeholders->mayBeIn(strtolower($text)));
    }

    #[Test]
    public function givesTheTagsOfTheMeaningsThatHoldOne(): void
    {
        $placeholders = self::placeholders();
        $openingTag = '((zminna source=a))';
        $text = $placeholders->of(self::value(self::TAG))
            . $placeholders->of(Meaning::nothing())
            . $placeholders->of(Meaning::fallbackStart(
                new SiteTag((new Scanner())->tags($openingTag)[0], 1),
            ))
            . $placeholders->of(Meaning::fallbackEnd('((/zminna))'));

        self::assertSame(
            [self::TAG, $openingTag],
            array_map(
                static fn($tag): string => $tag->text(),
                $placeholders->tags($text),
            ),
        );
    }

    #[Test]
    public function readsALongTag(): void
    {
        $id = str_repeat('aB3-_', 20_000);
        $text = self::placeholders()
            ->of(self::value("((zminna source=a id={$id} /))"));

        self::assertSame(
            ['id' => $id],
            self::placeholders()->tags($text)[0]->arguments(),
        );
    }

    /**
     * after a flush a placeholder that this request wrote
     * is read as one of an earlier request
     *
     * @param \Closure(Placeholders, string): mixed $asked
     */
    #[Test]
    #[DataProvider('questions')]
    public function forgetsEachPlaceholderOnceTheCacheOfWordPressIsFlushed(
        \Closure $asked,
        mixed $answerBefore,
        mixed $answerAfter,
    ): void {
        $runtimeCache = new RuntimeCacheStub();
        $placeholders = new Placeholders(
            new SigningKeyStub(),
            $runtimeCache,
        );
        $text = $placeholders->of(self::value(self::TAG));

        self::assertSame($answerBefore, $asked($placeholders, $text));

        $runtimeCache->lastFlushTime = '0.5 2';

        self::assertSame($answerAfter, $asked($placeholders, $text));
    }

    /**
     * what is asked of the placeholders about one that they wrote,
     * and the answers before and after a flush
     *
     * @return iterable<string, array{
     *     \Closure(Placeholders, string): mixed,
     *     mixed,
     *     mixed,
     * }>
     */
    public static function questions(): iterable
    {
        yield 'the text of the tag' => [
            static fn(Placeholders $placeholders, string $text): string
                => $placeholders->tags($text)[0]->text(),
            self::TAG,
            '((zminna source=post field=title id=5 /))',
        ];
        yield 'a copy in another case' => [
            static fn(Placeholders $placeholders, string $text): int
                => count($placeholders->in(strtoupper($text))->placeholders),
            1,
            0,
        ];
        yield 'whether a copy in another case may be there' => [
            static fn(Placeholders $placeholders, string $text): bool
                => $placeholders->mayBeIn(strtoupper($text)),
            true,
            false,
        ];
        yield 'a copy in another case after the next placeholder' => [
            static function (
                Placeholders $placeholders,
                string $text,
            ): int {
                $placeholders->of(self::value('((zminna source=b /))'));

                return count(
                    $placeholders->in(strtoupper($text))->placeholders,
                );
            },
            1,
            0,
        ];
    }

    private static function placeholders(): Placeholders
    {
        return new Placeholders(
            new SigningKeyStub(),
            new RuntimeCacheStub(),
        );
    }

    private static function value(string $tagText, int $siteId = 1): Meaning
    {
        return Meaning::value(
            new SiteTag((new Scanner())->tags($tagText)[0], $siteId),
        );
    }

    private static function withOtherDigit(string $text, int $offset): string
    {
        $digit = $text[$offset] === '7' ? '8' : '7';

        return substr_replace($text, $digit, $offset, 1);
    }
}
