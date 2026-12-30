<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Locale\Domain;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Locale\Domain\Locale;

final class LocaleTest extends TestCase
{
    #[Test]
    public function holdsTheLanguageTheScriptTheRegionAndTheVariants(): void
    {
        $locale = Locale::fromIdentifier('sl-Latn-IT-rozaj-biske');

        self::assertSame(
            ['sl', 'Latn', 'IT', ['biske', 'rozaj']],
            [
                $locale->language(),
                $locale->script(),
                $locale->region(),
                $locale->variants(),
            ],
        );
    }

    #[Test]
    public function holdsALanguageAlone(): void
    {
        $locale = Locale::fromIdentifier('uk');

        self::assertSame(
            ['uk', null, null, []],
            [
                $locale->language(),
                $locale->script(),
                $locale->region(),
                $locale->variants(),
            ],
        );
    }

    #[Test]
    public function holdsTheAttributesAndTheKeywordsOfTheUnicodeExtension(
    ): void {
        $locale = Locale::fromIdentifier(
            'en-u-foo-bar-nu-thai-ca-islamic-civil-kk',
        );

        self::assertSame(
            [
                ['bar', 'foo'],
                ['ca' => 'islamic-civil', 'kk' => 'true', 'nu' => 'thai'],
            ],
            [$locale->unicodeAttributes(), $locale->unicodeKeywords()],
        );
    }

    #[Test]
    public function holdsTheLanguageAndTheFieldsOfTheTransformExtension(
    ): void {
        $locale = Locale::fromIdentifier(
            'und-Cyrl-t-und-latn-m0-ungegn-2007-h0-hybrid',
        );

        self::assertSame(
            ['und-Latn', ['h0' => 'hybrid', 'm0' => 'ungegn-2007']],
            [
                $locale->transformLanguage()?->identifier(),
                $locale->transformFields(),
            ],
        );
    }

    #[Test]
    public function holdsTheFieldsOfATransformExtensionWithoutALanguage(
    ): void {
        $locale = Locale::fromIdentifier('ja-t-i0-handwrit');

        self::assertSame(
            [null, ['i0' => 'handwrit']],
            [$locale->transformLanguage(), $locale->transformFields()],
        );
    }

    #[Test]
    public function holdsTheOtherExtensionsAndThePrivateUse(): void
    {
        $locale = Locale::fromIdentifier('en-b-warble-a-bbb-ccc-x-sie-1');

        self::assertSame(
            [['a' => ['bbb', 'ccc'], 'b' => ['warble']], ['sie', '1']],
            [$locale->otherExtensions(), $locale->privateUse()],
        );
    }

    #[Test]
    public function holdsNoExtensionWhereTheIdentifierNamesNone(): void
    {
        $locale = Locale::fromIdentifier('de-DE');

        self::assertSame(
            [[], [], null, [], [], []],
            [
                $locale->unicodeAttributes(),
                $locale->unicodeKeywords(),
                $locale->transformLanguage(),
                $locale->transformFields(),
                $locale->otherExtensions(),
                $locale->privateUse(),
            ],
        );
    }

    /**
     * texts that are well-formed by the grammar of UTS #35,
     * each with the identifier of its locale
     *
     * @return iterable<string, array{string, string}>
     */
    public static function identifiers(): iterable
    {
        yield 'language' => ['de', 'de'];
        yield 'language of three letters' => ['ceb', 'ceb'];
        yield 'language of five letters' => ['abcde', 'abcde'];
        yield 'language of eight letters' => ['abcdefgh', 'abcdefgh'];
        yield 'language in capitals' => ['EN', 'en'];
        yield 'region' => ['de-DE', 'de-DE'];
        yield 'region after an underscore' => ['pt_BR', 'pt-BR'];
        yield 'region in lower case' => ['pt-br', 'pt-BR'];
        yield 'region of digits' => ['es-419', 'es-419'];
        yield 'script in lower case' => ['sr-latn', 'sr-Latn'];
        yield 'script in capitals' => ['sr_LATN', 'sr-Latn'];
        yield 'script and region' => ['zh-hant-tw', 'zh-Hant-TW'];
        yield 'variant in capitals' => ['de-DE-FORMAL', 'de-DE-formal'];
        yield 'variant without a region' => ['ca-valencia', 'ca-valencia'];
        yield 'variant that starts with a digit' => ['de-1996', 'de-1996'];
        yield 'variants out of order' => [
            'sl-rozaj-biske-1994',
            'sl-1994-biske-rozaj',
        ];
        yield 'no language' => ['und', 'und'];
        yield 'root' => ['root', 'und'];
        yield 'root with an extension' => ['root_u_cu_usd', 'und-u-cu-usd'];
        yield 'script first' => ['Latn_DE', 'und-Latn-DE'];
        yield 'attributes and keys out of order, a type true' => [
            'en-u-foo-bar-nu-thai-ca-buddhist-kk-true',
            'en-u-bar-foo-ca-buddhist-kk-nu-thai',
        ];
        yield 'extensions out of order' => [
            'en-u-yyy-t-xxx',
            'en-t-xxx-u-yyy',
        ];
        yield 'unicode extension after one of a later letter' => [
            'en-z-foo-u-ca-gregory',
            'en-u-ca-gregory-z-foo',
        ];
        yield 'extension in capitals' => [
            'th-TH-U-CA-GREGORY',
            'th-TH-u-ca-gregory',
        ];
        yield 'language of the transform extension with a script' => [
            'und-Cyrl-t-und-Latn-m0-ungegn-2007',
            'und-Cyrl-t-und-latn-m0-ungegn-2007',
        ];
        yield 'fields of the transform extension out of order' => [
            'ja-t-m0-bgn-h0-hybrid',
            'ja-t-h0-hybrid-m0-bgn',
        ];
        yield 'field of the transform extension with the value true' => [
            'en-t-h0-true',
            'en-t-h0-true',
        ];
        yield 'extension of a digit after one of a letter' => [
            'en-a-bbb-1-ccc',
            'en-1-ccc-a-bbb',
        ];
        yield 'shortest and longest subtag of another extension' => [
            'en-a-bb-abcdefgh',
            'en-a-bb-abcdefgh',
        ];
        yield 'attribute twice' => ['en-u-foo-foo', 'en-u-foo'];
        yield 'key that starts with a digit' => ['en-u-1a-foo', 'en-u-1a-foo'];
        yield 'letter of an extension in the private use' => [
            'en-x-abc-u-ca-gregory',
            'en-x-abc-u-ca-gregory',
        ];
        yield 'private use of one character' => ['de-x-a-1', 'de-x-a-1'];
    }

    #[Test]
    #[DataProvider('identifiers')]
    public function writesItsIdentifierInOneForm(
        string $text,
        string $identifier,
    ): void {
        self::assertSame(
            $identifier,
            (Locale::fromIdentifier($text))->identifier(),
        );
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function nonIdentifiers(): iterable
    {
        yield 'empty text' => [''];
        yield 'space between the subtags' => ['de DE'];
        yield 'no subtag after a separator' => ['de-'];
        yield 'no subtag before a separator' => ['-DE'];
        yield 'two separators in a row' => ['de--DE'];
        yield 'language of one letter' => ['d'];
        yield 'language of nine letters' => ['abcdefghi'];
        yield 'digits first' => ['419'];
        yield 'language with a digit' => ['abcd1'];
        yield 'subtag of nine characters' => ['de-abcdefghi'];
        yield 'region of three letters' => ['de-DEU-foo'];
        yield 'region of two digits' => ['de-12'];
        yield 'variant of three characters' => ['de-1ab'];
        yield 'subtag that is no field in its place' => ['de-DE-sie-foo'];
        yield 'script after a region' => ['zh-TW-Hant-foo'];
        yield 'subtag after root' => ['root-DE-foo'];
        yield 'variant twice' => ['de-1996-fonipa-1996'];
        yield 'extension twice' => ['en-u-ca-buddhist-u-cf-standard'];
        yield 'extension of two characters' => ['en-US-ab-cde'];
        yield 'key twice' => ['en-u-ca-buddhist-ca'];
        yield 'key of the transform extension twice' => [
            'ja-t-h0-hybrid-h0-hybrid',
        ];
        yield 'variant of the transformed language twice' => [
            'ja-t-de-1996-1996',
        ];
        yield 'variant of the transformed language as WordPress spells it' => [
            'en-t-pt-ao90',
        ];
        yield 'key of the transform extension without a value' => [
            'ja-t-h0',
        ];
        yield 'key of the transform extension that starts with a digit' => [
            'en-t-10-foo',
        ];
        yield 'key of the transform extension that ends with a letter' => [
            'en-t-de-de-ab-foo',
        ];
        yield 'unicode extension without a subtag' => ['en-u'];
        yield 'transform extension without a subtag' => ['en-t'];
        yield 'other extension without a subtag' => ['en-a'];
        yield 'private use without a subtag' => ['en-x'];
        yield 'other extension with a subtag of one character' => [
            'en-a-b',
        ];
        yield 'encoding of a POSIX locale' => ['de_DE.UTF-8'];
        yield 'modifier of a POSIX locale' => ['sr_RS@latin'];
        yield 'markup' => ['de<b>'];
        yield 'line break after an identifier' => ["de-DE\n"];
        yield 'NUL byte after an identifier' => ["de-DE\0"];
        yield 'letter outside ASCII' => ["d\u{0435}"];
        yield 'null' => [null];
        yield 'integer' => [419];
        yield 'list of an identifier' => [['de-DE']];
    }

    #[Test]
    #[DataProvider('nonIdentifiers')]
    public function givesNoLocaleForAValueThatIsNoIdentifier(
        mixed $value,
    ): void {
        self::assertNull(Locale::tryFromIdentifier($value));
    }

    #[Test]
    public function givesTheLocaleOfATextThatIsAnIdentifier(): void
    {
        self::assertEquals(
            Locale::fromIdentifier('pt-BR'),
            Locale::tryFromIdentifier('pt_br'),
        );
    }

    #[Test]
    public function refusesATextThatIsNoIdentifier(): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException(
            'the text "de DE" is no locale identifier. a locale identifier'
            . ' is subtags of letters and digits joined by "-" or "_":'
            . ' a language, then a script, a region, variants'
            . ' and extensions, such as "de-DE" or "zh-Hant-TW".',
        ));

        Locale::fromIdentifier('de DE');
    }

    #[Test]
    public function equalsALocaleOfAnotherSeparatorCaseAndOrder(): void
    {
        $locale = Locale::fromIdentifier(
            'sl_it_ROZAJ_biske_u_NU_latn_CA_gregory',
        );

        self::assertTrue($locale->equals(
            Locale::fromIdentifier('sl-IT-biske-rozaj-u-ca-gregory-nu-latn'),
        ));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function differentLocales(): iterable
    {
        yield 'region' => ['de', 'de-DE'];
        yield 'keyword' => ['ar-EG', 'ar-EG-u-nu-latn'];
        yield 'private use' => ['de-DE', 'de-DE-x-sie'];
        yield 'language and its alias' => ['iw', 'he'];
    }

    #[Test]
    #[DataProvider('differentLocales')]
    public function differsFromALocaleOfAnotherIdentifier(
        string $identifier,
        string $other,
    ): void {
        $locale = Locale::fromIdentifier($identifier);

        self::assertFalse($locale->equals(Locale::fromIdentifier($other)));
    }

    /**
     * @return iterable<string, array{string, string, string|null}>
     */
    public static function typesOfKeys(): iterable
    {
        yield 'key with a type' => ['th-u-ca-gregory-nu-thai', 'nu', 'thai'];
        yield 'key in capitals' => ['th-u-nu-thai', 'NU', 'thai'];
        yield 'type of two subtags' => [
            'ar-u-ca-islamic-civil',
            'ca',
            'islamic-civil',
        ];
        yield 'key without a type' => ['de-u-kn', 'kn', 'true'];
        yield 'key that the locale has not' => ['th-u-nu-thai', 'ca', null];
        yield 'locale without the extension' => ['th', 'nu', null];
    }

    #[Test]
    #[DataProvider('typesOfKeys')]
    public function givesTheTypeOfAKeyOfTheUnicodeExtension(
        string $identifier,
        string $key,
        ?string $type,
    ): void {
        self::assertSame(
            $type,
            (Locale::fromIdentifier($identifier))->unicodeType($key),
        );
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function addedKeywords(): iterable
    {
        yield 'locale without the extension' => [
            'ar-EG',
            'nu',
            'latn',
            'ar-EG-u-nu-latn',
        ];
        yield 'key before the keys of the locale' => [
            'th-TH-u-nu-thai',
            'ca',
            'gregory',
            'th-TH-u-ca-gregory-nu-thai',
        ];
        yield 'key that the locale has' => [
            'ar-EG-u-nu-arab',
            'nu',
            'latn',
            'ar-EG-u-nu-latn',
        ];
        yield 'key and type in capitals' => [
            'de-DE',
            'CU',
            'USD',
            'de-DE-u-cu-usd',
        ];
        yield 'type of two subtags' => [
            'ar',
            'ca',
            'islamic-civil',
            'ar-u-ca-islamic-civil',
        ];
        yield 'type true' => ['de', 'kn', 'true', 'de-u-kn'];
        yield 'locale with every other part' => [
            'sr-Latn-RS-ekavsk-a-bbb-t-en-m0-bgn-u-attr-x-sie',
            'nu',
            'latn',
            'sr-Latn-RS-ekavsk-a-bbb-t-en-m0-bgn-u-attr-nu-latn-x-sie',
        ];
    }

    #[Test]
    #[DataProvider('addedKeywords')]
    public function givesTheLocaleWithTheTypeOfAKey(
        string $identifier,
        string $key,
        string $type,
        string $withKeyword,
    ): void {
        $locale = Locale::fromIdentifier($identifier);

        self::assertSame(
            $withKeyword,
            $locale->withUnicodeKeyword($key, $type)->identifier(),
        );
    }

    #[Test]
    public function staysTheSameWhereAKeywordIsAdded(): void
    {
        $locale = Locale::fromIdentifier('ar-EG');

        $locale->withUnicodeKeyword('nu', 'latn');

        self::assertSame('ar-EG', $locale->identifier());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function nonKeywords(): iterable
    {
        yield 'key of one character' => ['n', 'latn'];
        yield 'key of three characters' => ['num', 'latn'];
        yield 'key that ends with a digit' => ['n1', 'latn'];
        yield 'empty type' => ['nu', ''];
        yield 'type of two characters' => ['nu', 'la'];
        yield 'type of nine characters' => ['nu', 'abcdefghi'];
        yield 'type with a subtag of two characters' => ['ca', 'islamic-ci'];
        yield 'type with a space' => ['nu', 'la tn'];
        yield 'type that goes on with a key' => ['nu', 'latn-ca-gregory'];
    }

    #[Test]
    #[DataProvider('nonKeywords')]
    public function refusesAKeywordThatIsNotWellFormed(
        string $key,
        string $type,
    ): void {
        $locale = Locale::fromIdentifier('ar-EG');

        $this->expectException(\InvalidArgumentException::class);

        $locale->withUnicodeKeyword($key, $type);
    }

    #[Test]
    public function namesTheKeyAndTheTypeOfAKeywordThatItRefuses(): void
    {
        $locale = Locale::fromIdentifier('ar-EG');

        $this->expectExceptionObject(new \InvalidArgumentException(
            'the key "N1" with the type "la tn" is no keyword of a locale.'
            . ' a key is a letter or a digit, then a letter, and a type'
            . ' is subtags of three to eight letters and digits'
            . ' joined by "-", such as "nu" and "latn".',
        ));

        $locale->withUnicodeKeyword('N1', 'la tn');
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function leftOutKeywords(): iterable
    {
        yield 'only key of the locale' => ['ar-EG-u-nu-latn', 'nu', 'ar-EG'];
        yield 'key among others' => [
            'th-TH-u-ca-gregory-nu-thai',
            'nu',
            'th-TH-u-ca-gregory',
        ];
        yield 'key without a type' => ['de-u-kn', 'kn', 'de'];
        yield 'key in capitals' => ['ar-EG-u-nu-latn', 'NU', 'ar-EG'];
        yield 'key that the locale has not' => [
            'th-TH-u-nu-thai',
            'ca',
            'th-TH-u-nu-thai',
        ];
        yield 'locale with every other part' => [
            'sr-Latn-RS-ekavsk-a-bbb-t-en-m0-bgn-u-attr-nu-latn-x-sie',
            'nu',
            'sr-Latn-RS-ekavsk-a-bbb-t-en-m0-bgn-u-attr-x-sie',
        ];
    }

    #[Test]
    #[DataProvider('leftOutKeywords')]
    public function givesTheLocaleWithoutAKey(
        string $identifier,
        string $key,
        string $withoutKeyword,
    ): void {
        $locale = Locale::fromIdentifier($identifier);

        self::assertSame(
            $withoutKeyword,
            $locale->withoutUnicodeKeyword($key)->identifier(),
        );
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function localesWithAndWithoutALanguage(): iterable
    {
        yield 'a language' => ['de-DE', true];
        yield 'no language' => ['und', false];
        yield 'no language, as CLDR writes it' => ['root', false];
        yield 'a script in the first place' => ['Latn-DE', false];
        yield 'no language with a private use' => ['und-x-formal', false];
    }

    #[Test]
    #[DataProvider('localesWithAndWithoutALanguage')]
    public function tellsWhetherItNamesALanguage(
        string $identifier,
        bool $hasLanguage,
    ): void {
        $locale = Locale::fromIdentifier($identifier);

        self::assertSame($hasLanguage, $locale->hasLanguage());
    }
}
