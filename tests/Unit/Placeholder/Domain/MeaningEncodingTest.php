<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Placeholder\Domain;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Placeholder\Domain\Meaning;
use Polunich\Zminna\Placeholder\Domain\MeaningEncoding;
use Polunich\Zminna\Placeholder\Domain\MeaningKind;
use Polunich\Zminna\Placeholder\Domain\SiteTag;
use Polunich\Zminna\Tag\Domain\Grammar;
use Polunich\Zminna\Tag\Domain\Scanner\Scanner;
use Polunich\Zminna\Tag\Domain\Tag;

final class MeaningEncodingTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function tagTexts(): iterable
    {
        yield 'a source alone' => ['((zminna source=a /))'];
        yield 'a source of two parts' => ['((zminna source=petstore/pet /))'];
        yield 'names that the encoding knows' => [
            '((zminna source=post id=5 field=title /))',
        ];
        yield 'names that the encoding spells' => [
            '((zminna source=a sku=1 a_2=2 zz=3 /))',
        ];
        yield 'a name that starts as a known one' => [
            '((zminna source=a idx=1 fields=2 /))',
        ];
        yield 'a formatter with known and spelled arguments' => [
            '((zminna source=a format=currency format_currency=EUR'
                . ' format_decimals=2 format_locale=uk_UA /))',
        ];
        yield 'capitals' => ['((zminna source=a id=ABCDEFGH /))'];
        yield 'letters of both cases' => ['((zminna source=a id=aBcDeFgH /))'];
        yield 'dots, hyphens and underscores' => [
            '((zminna source=my-plugin/pet-photo id=a.b-c_d.e /))',
        ];
        yield 'every character of a value' => [
            '((zminna source=a id=' . Grammar::PART_CHARACTERS . ' /))',
        ];
        yield 'every character of a name' => [
            '((zminna source=a a' . Grammar::NAME_CHARACTERS . '=1 /))',
        ];
        yield 'a long value' => [
            '((zminna source=a id=' . str_repeat('aB3', 2_000) . ' /))',
        ];
        yield 'slashes, and dots at the ends' => [
            '((zminna source=a id=.a/b..c/ /))',
        ];
        yield 'words' => [
            '((zminna source=a city=New York (US) id=5 /))',
        ];
        yield 'words of an argument of a formatter' => [
            '((zminna source=a format=date format_pattern=l, j F Y H:i /))',
        ];
        yield 'letters outside ASCII' => [
            "((zminna source=a city=\u{041A}\u{0438}\u{0457}\u{0432} /))",
        ];
        yield 'characters that a tag holds as references' => [
            '((zminna source=a id=&#034;a&#034; b&#061;&lt;c&gt; &#091;d /))',
        ];
    }

    #[Test]
    #[DataProvider('tagTexts')]
    public function readsTheTagThatItWrote(string $tagText): void
    {
        $tag = self::tag($tagText);
        $meaning = self::decoded(Meaning::value(new SiteTag($tag, 1)));

        self::assertSame(MeaningKind::Value, $meaning->kind);
        self::assertSameTag($tag, $meaning->siteTag?->tag);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function siteIds(): iterable
    {
        yield 'the first site' => [1];
        yield 'the second site' => [2];
        yield 'a site with zeros in its ID' => [100_200];
        yield 'the last site there can be' => [PHP_INT_MAX];
    }

    #[Test]
    #[DataProvider('siteIds')]
    public function readsTheSiteOfTheTag(int $siteId): void
    {
        $tag = self::tag('((zminna source=post id=5 field=title /))');

        self::assertSame(
            $siteId,
            self::decoded(Meaning::value(new SiteTag($tag, $siteId)))
                ->siteTag?->siteId,
        );
    }

    #[Test]
    public function readsTheStartOfAFallbackAsAnOpeningTag(): void
    {
        $tag = self::tag('((zminna source=post field=title id=5))');
        $meaning = self::decoded(
            Meaning::fallbackStart(new SiteTag($tag, 3)),
        );

        self::assertSame(MeaningKind::FallbackStart, $meaning->kind);
        self::assertSame($tag->text(), $meaning->tagText());
        self::assertSame(3, $meaning->siteTag?->siteId);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function closingTags(): iterable
    {
        $closingTags = [
            '((/zminna))',
            '(( /zminna))',
            '((/zminna ))',
            '(( /zminna ))',
        ];

        foreach ($closingTags as $closingTag) {
            yield $closingTag => [$closingTag];
        }
    }

    #[Test]
    #[DataProvider('closingTags')]
    public function readsEachFormOfAClosingTag(string $closingTag): void
    {
        self::assertEquals(
            Meaning::fallbackEnd($closingTag),
            self::decoded(Meaning::fallbackEnd($closingTag)),
        );
    }

    #[Test]
    public function readsNothing(): void
    {
        self::assertEquals(
            Meaning::nothing(),
            self::decoded(Meaning::nothing()),
        );
    }

    #[Test]
    public function readsAMeaningWithZerosAfterItsDigits(): void
    {
        $encoding = new MeaningEncoding();
        $tag = self::tag('((zminna source=post id=5 field=title /))');
        $digits = $encoding->encoded(Meaning::value(new SiteTag($tag, 1)));

        self::assertSameTag(
            $tag,
            $encoding->decoded([...$digits, 0, 0, 0, 0, 0])->siteTag?->tag,
        );
    }

    /**
     * @return iterable<string, array{Meaning, list<int>}>
     */
    public static function digitsOfMeanings(): iterable
    {
        $tag = '((zminna source=post field=title id=5 /))';

        yield 'a value' => [
            self::value($tag),
            [23, 39, 22, 1, 31, 45, 10, 58, 16, 2, 27, 15, 37],
        ];
        yield 'a value of another site' => [
            self::value($tag, 2507),
            [55, 46, 1, 12, 52, 12, 22, 4, 54, 23, 26, 16, 24, 53, 31, 48],
        ];
        yield 'a name that is spelled out, and separators' => [
            self::value(
                '((zminna source=my-plugin/pet-photo sku_2=a.b-c_d /))',
            ),
            [
                21, 57, 13, 0, 29, 12, 30, 55, 18, 37, 48, 12, 27, 48, 47,
                29, 52, 22, 31, 15, 12, 20, 47, 37, 15, 52, 53, 55, 51, 9,
                5, 48, 21,
            ],
        ];
        yield 'a word in capitals' => [
            self::value('((zminna source=shop/price meta=ABC-RTZ12 /))'),
            [
                25, 23, 54, 56, 51, 49, 43, 0, 19, 59, 0, 38, 5, 21, 27, 56,
                55, 30, 41, 53, 29,
            ],
        ];
        yield 'a word of both cases' => [
            self::value('((zminna source=a id=1BxiMVs0XRA5nF /))'),
            [
                14, 14, 10, 1, 5, 47, 18, 14, 33, 58, 54, 4, 22, 20, 24, 25,
                58, 44, 15,
            ],
        ];
        yield 'a formatter of money' => [
            self::value(
                '((zminna source=post id=5 meta=price format=currency'
                    . ' format_currency=EUR format_decimals=2'
                    . ' format_rounding_mode=half_even /))',
            ),
            [
                23, 39, 22, 1, 31, 7, 34, 59, 50, 41, 27, 58, 33, 3, 37, 6,
                10, 37, 32, 9, 41, 27, 42, 26, 14, 1, 0, 12, 34, 54, 38, 45,
                42, 30, 24, 40, 43, 47, 19, 55,
            ],
        ];
        yield 'a formatter of dates' => [
            self::value(
                '((zminna source=post field=date id=5 format=date'
                    . ' format_pattern=Y /))',
            ),
            [
                23, 39, 22, 1, 31, 36, 44, 48, 58, 59, 4, 10, 43, 20, 31, 8,
                44, 29, 7, 31,
            ],
        ];
        yield 'words of a date' => [
            self::value(
                '((zminna source=post field=date id=5 format=date'
                    . ' format_pattern=j F Y, H:i /))',
            ),
            [
                23, 39, 22, 1, 31, 36, 44, 48, 58, 59, 4, 10, 43, 20, 31, 8, 44,
                30, 52, 32, 53, 16, 6, 19, 55, 45, 24, 29, 51, 1, 17,
            ],
        ];
        yield 'letters outside ASCII' => [
            self::value(
                "((zminna source=shop/price city=\u{041A}\u{0438}"
                    . "\u{0457}\u{0432} \u{6771}\u{4EAC} /))",
            ),
            [
                25, 23, 54, 56, 51, 49, 43, 0, 19, 58, 55, 44, 48, 27, 16, 35,
                17, 55, 34, 51, 7, 48, 35, 27, 49, 38, 17, 51, 42, 32, 33,
            ],
        ];
        yield 'the start of a fallback' => [
            Meaning::fallbackStart(new SiteTag(
                self::tag('((zminna source=post field=title id=5))'),
                1,
            )),
            [4, 54, 14, 24, 32, 25, 33, 21, 10, 30, 39, 46, 50, 3],
        ];
        yield 'nothing' => [Meaning::nothing(), []];
        yield 'the shortest closing tag' => [
            Meaning::fallbackEnd('((/zminna))'),
            [2],
        ];
        yield 'a closing tag with a space after its start' => [
            Meaning::fallbackEnd('(( /zminna))'),
            [3, 40],
        ];
        yield 'a closing tag with a space before its end' => [
            Meaning::fallbackEnd('((/zminna ))'),
            [3, 42],
        ];
        yield 'a closing tag with both spaces' => [
            Meaning::fallbackEnd('(( /zminna ))'),
            [3, 44],
        ];
    }

    /**
     * a text that code keeps holds these digits in its placeholders,
     * and a later request reads them with the same tables.
     * other digits here are another encoding:
     * `VERSION` tells it from this one where no table changed.
     * the arguments stand in the order of their names, as a tag is read
     *
     * @param list<int> $digits
     */
    #[Test]
    #[DataProvider('digitsOfMeanings')]
    public function writesAMeaningInTheDigitsThatKeptTextsHold(
        Meaning $meaning,
        array $digits,
    ): void {
        $encoding = new MeaningEncoding();

        self::assertSame($digits, $encoding->encoded($meaning));
        self::assertSame($meaning->kind, $encoding->decoded($digits)->kind);
        self::assertSame(
            $meaning->tagText(),
            $encoding->decoded($digits)->tagText(),
        );
    }

    /**
     * the identifier is signed with each placeholder: once it changes,
     * a text that code keeps shows nothing in place of its placeholders
     * until that code makes the text again.
     * it changes with every symbol, frequency and number of the coder
     */
    #[Test]
    public function tellsItselfFromAnotherEncodingByItsTables(): void
    {
        self::assertSame(
            '1-e2473643fa2d70ab83870c807dd988bb'
                . '7dffc7031623ba9cab716b2c03d651ff',
            (new MeaningEncoding())->identifier(),
        );
    }

    /**
     * a meaning that the encoding cannot write is an error of the code
     * that made it, and no text gets a placeholder that means another one
     */
    #[Test]
    public function refusesAClosingTagThatTheScannerReadsNowhere(): void
    {
        $encoding = new MeaningEncoding();

        $this->expectException(\DomainException::class);

        $encoding->encoded(Meaning::fallbackEnd('((/zminna  ))'));
    }

    private static function value(string $tagText, int $siteId = 1): Meaning
    {
        return Meaning::value(new SiteTag(self::tag($tagText), $siteId));
    }

    private static function decoded(Meaning $meaning): Meaning
    {
        return (new MeaningEncoding())->decoded(
            (new MeaningEncoding())->encoded($meaning),
        );
    }

    private static function tag(string $tagText): Tag
    {
        return (new Scanner())->tags($tagText)[0];
    }

    private static function assertSameTag(Tag $expected, ?Tag $actual): void
    {
        self::assertNotNull($actual);
        self::assertSame($expected->source(), $actual->source());
        self::assertSame($expected->arguments(), $actual->arguments());
        self::assertSame($expected->format(), $actual->format());
        self::assertSame(
            $expected->formatArguments(),
            $actual->formatArguments(),
        );
        self::assertSame($expected->opensFallback(), $actual->opensFallback());
    }
}
