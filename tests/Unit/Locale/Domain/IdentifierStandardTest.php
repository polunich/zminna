<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Locale\Domain;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Locale\Domain\IdentifierStandard;
use Polunich\Zminna\Locale\Domain\Locale;

final class IdentifierStandardTest extends TestCase
{
    /**
     * the identifiers of CLDR are those that UTS #35 gives
     * for the identifiers of BCP 47
     *
     * @return iterable<string, array{string, IdentifierStandard, string}>
     */
    public static function writtenIdentifiers(): iterable
    {
        yield 'BCP 47' => [
            'th-TH-u-ca-gregory-nu-thai',
            IdentifierStandard::Bcp47,
            'th-TH-u-ca-gregory-nu-thai',
        ];
        yield 'CLDR' => [
            'th-TH-u-ca-gregory-nu-thai',
            IdentifierStandard::Cldr,
            'th_TH_u_ca_gregory_nu_thai',
        ];
        yield 'CLDR, a type of two subtags' => [
            'ar-u-ca-islamic-civil',
            IdentifierStandard::Cldr,
            'ar_u_ca_islamic_civil',
        ];
        yield 'CLDR, no language' => ['und', IdentifierStandard::Cldr, 'root'];
        yield 'CLDR, no language with a region' => [
            'und-US',
            IdentifierStandard::Cldr,
            'und_US',
        ];
        yield 'CLDR, no language with a script' => [
            'und-Latn',
            IdentifierStandard::Cldr,
            'und_Latn',
        ];
        yield 'CLDR, no language with a variant' => [
            'und-fonipa',
            IdentifierStandard::Cldr,
            'und_fonipa',
        ];
        yield 'CLDR, no language with an extension' => [
            'und-u-cu-USD',
            IdentifierStandard::Cldr,
            'root_u_cu_usd',
        ];
        yield 'BCP 47, no language with an extension' => [
            'root_u_cu_usd',
            IdentifierStandard::Bcp47,
            'und-u-cu-usd',
        ];
        yield 'WordPress' => [
            'zh-Hant-TW',
            IdentifierStandard::WordPress,
            'zh_Hant_TW',
        ];
        yield 'WordPress, a variant' => [
            'de-DE-formal',
            IdentifierStandard::WordPress,
            'de_DE_formal',
        ];
        yield 'WordPress, a variant that it spells in its own way' => [
            'pt-PT-ao1990',
            IdentifierStandard::WordPress,
            'pt_PT_ao90',
        ];
        yield 'WordPress, the private use' => [
            'de-DE-x-sie-2',
            IdentifierStandard::WordPress,
            'de_DE_sie_2',
        ];
        yield 'WordPress, a variant before the private use' => [
            'de-DE-formal-x-sie',
            IdentifierStandard::WordPress,
            'de_DE_formal_sie',
        ];
        yield 'WordPress, extensions' => [
            'ar-EG-a-bbb-t-en-u-nu-latn',
            IdentifierStandard::WordPress,
            'ar_EG',
        ];
        yield 'WordPress, no language' => [
            'und',
            IdentifierStandard::WordPress,
            'und',
        ];
    }

    #[Test]
    #[DataProvider('writtenIdentifiers')]
    public function writesTheIdentifierOfALocale(
        string $bcp47Identifier,
        IdentifierStandard $standard,
        string $identifier,
    ): void {
        $locale = Locale::fromIdentifier($bcp47Identifier);

        self::assertSame($identifier, $locale->identifier($standard));
    }

    /**
     * @return iterable<string, array{string, IdentifierStandard, string}>
     */
    public static function readIdentifiers(): iterable
    {
        yield 'BCP 47, an identifier of CLDR' => [
            'th_TH_u_ca_gregory',
            IdentifierStandard::Bcp47,
            'th-TH-u-ca-gregory',
        ];
        yield 'CLDR, an identifier of BCP 47' => [
            'th-TH-u-ca-gregory',
            IdentifierStandard::Cldr,
            'th-TH-u-ca-gregory',
        ];
        yield 'CLDR, root' => ['root', IdentifierStandard::Cldr, 'und'];
        yield 'CLDR, a script first' => [
            'Latn_DE',
            IdentifierStandard::Cldr,
            'und-Latn-DE',
        ];
        yield 'WordPress' => ['de_DE', IdentifierStandard::WordPress, 'de-DE'];
        yield 'WordPress, a variant' => [
            'de_CH_informal',
            IdentifierStandard::WordPress,
            'de-CH-informal',
        ];
        yield 'WordPress, a variant that it spells in its own way' => [
            'pt_PT_ao90',
            IdentifierStandard::WordPress,
            'pt-PT-ao1990',
        ];
        yield 'WordPress, the variant as the registry spells it' => [
            'pt_PT_ao1990',
            IdentifierStandard::WordPress,
            'pt-PT-ao1990',
        ];
        yield 'WordPress, a part that is no field in its place' => [
            'de_DE_sie',
            IdentifierStandard::WordPress,
            'de-DE-x-sie',
        ];
        yield 'WordPress, parts after one that is no field' => [
            'de_DE_sie_formal_a',
            IdentifierStandard::WordPress,
            'de-DE-x-sie-formal-a',
        ];
        yield 'WordPress, a part that is no field after a variant' => [
            'de_DE_formal_sie',
            IdentifierStandard::WordPress,
            'de-DE-formal-x-sie',
        ];
        yield 'WordPress, a part that is no field after the language' => [
            'de_DEU',
            IdentifierStandard::WordPress,
            'de-x-deu',
        ];
        yield 'WordPress, an identifier of BCP 47 with an extension' => [
            'ar-EG-u-nu-latn',
            IdentifierStandard::WordPress,
            'ar-EG-u-nu-latn',
        ];
        yield 'WordPress, the private use' => [
            'de-DE-x-sie',
            IdentifierStandard::WordPress,
            'de-DE-x-sie',
        ];
    }

    #[Test]
    #[DataProvider('readIdentifiers')]
    public function readsATextByTheNamedStandard(
        string $text,
        IdentifierStandard $standard,
        string $bcp47Identifier,
    ): void {
        $locale = Locale::fromIdentifier($text, $standard);

        self::assertSame($bcp47Identifier, $locale->identifier());
    }

    /**
     * `de_DE_sie` names a locale by the standard of WordPress alone
     */
    #[Test]
    public function readsATextByBcp47WhereNoStandardIsNamed(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Locale::fromIdentifier('de_DE_sie');
    }

    /**
     * @return iterable<string, array{string, IdentifierStandard}>
     */
    public static function unreadTexts(): iterable
    {
        yield 'BCP 47, a variant in the spelling of WordPress' => [
            'pt_PT_ao90',
            IdentifierStandard::Bcp47,
        ];
        yield 'CLDR, a variant in the spelling of WordPress' => [
            'pt_PT_ao90',
            IdentifierStandard::Cldr,
        ];
        yield 'BCP 47, a part that is no field in its place' => [
            'de_DE_sie_foo',
            IdentifierStandard::Bcp47,
        ];
        yield 'WordPress, no part before a separator' => [
            '_DE',
            IdentifierStandard::WordPress,
        ];
        yield 'WordPress, no part after a separator' => [
            'de_',
            IdentifierStandard::WordPress,
        ];
        yield 'WordPress, two separators in a row' => [
            'de__DE',
            IdentifierStandard::WordPress,
        ];
        yield 'WordPress, a language of one letter' => [
            'd_DE',
            IdentifierStandard::WordPress,
        ];
        yield 'WordPress, a part of nine characters' => [
            'de_DE_abcdefghi',
            IdentifierStandard::WordPress,
        ];
        yield 'WordPress, a variant twice' => [
            'pt_PT_ao90_ao1990',
            IdentifierStandard::WordPress,
        ];
        yield 'WordPress, its spelling of a variant in an extension' => [
            'en-t-pt-ao90',
            IdentifierStandard::WordPress,
        ];
        yield 'WordPress, an extension without a subtag' => [
            'de_DE_u',
            IdentifierStandard::WordPress,
        ];
        yield 'WordPress, the encoding of a POSIX locale' => [
            'de_DE.UTF-8',
            IdentifierStandard::WordPress,
        ];
    }

    #[Test]
    #[DataProvider('unreadTexts')]
    public function givesNoLocaleForATextThatTheStandardCannotRead(
        string $text,
        IdentifierStandard $standard,
    ): void {
        self::assertNull(Locale::tryFromIdentifier($text, $standard));
    }

    /**
     * each name of WordPress that GlotPress knows:
     * the values of `wp_locale` in its `locales/locales.php`
     *
     * @return iterable<string, array{string}>
     */
    public static function wordPressNames(): iterable
    {
        $names = file(
            __DIR__ . '/data/wordpress-locale-names.txt',
            FILE_IGNORE_NEW_LINES,
        );

        foreach ($names === false ? [] : $names as $name) {
            yield $name => [$name];
        }
    }

    #[Test]
    #[DataProvider('wordPressNames')]
    public function writesTheNameOfWordPressThatItRead(string $name): void
    {
        $locale = Locale::fromIdentifier($name, IdentifierStandard::WordPress);

        self::assertSame(
            $name,
            $locale->identifier(IdentifierStandard::WordPress),
        );
    }

    /**
     * a part that the notation cannot place goes to the private use,
     * which means nothing to other software:
     * a name that fails here has a variant to add to `WordPressNotation`
     */
    #[Test]
    #[DataProvider('wordPressNames')]
    public function placesEveryPartOfANameOfWordPress(string $name): void
    {
        $locale = Locale::fromIdentifier($name, IdentifierStandard::WordPress);

        self::assertSame([], $locale->privateUse());
    }
}
