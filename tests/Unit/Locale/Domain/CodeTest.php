<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Locale\Domain;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Locale\Domain\Code;
use Polunich\Zminna\Locale\Domain\Locale;

final class CodeTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function codes(): iterable
    {
        yield 'language' => ['de', 'de'];
        yield 'language of three letters' => ['ceb', 'ceb'];
        yield 'language in capitals' => ['EN', 'en'];
        yield 'region' => ['de_DE', 'de_DE'];
        yield 'region after a hyphen' => ['pt-BR', 'pt_BR'];
        yield 'region in lower case' => ['pt-br', 'pt_BR'];
        yield 'language in capitals with a region' => ['PT_BR', 'pt_BR'];
        yield 'region of digits' => ['es-419', 'es_419'];
        yield 'script' => ['sr-latn', 'sr_Latn'];
        yield 'script in capitals' => ['sr_LATN', 'sr_Latn'];
        yield 'script and region' => ['zh-hant-tw', 'zh_Hant_TW'];
        yield 'variant' => ['de_DE_formal', 'de_DE_formal'];
        yield 'variant in capitals' => ['de_de_FORMAL', 'de_DE_formal'];
        yield 'variant without a region' => ['ca_valencia', 'ca_valencia'];
        yield 'variant of four characters with digits' => [
            'pt_PT_ao90',
            'pt_PT_ao90',
        ];
        yield 'variant of two characters with a digit' => [
            'de_DE_A1',
            'de_DE_a1',
        ];
    }

    #[Test]
    #[DataProvider('codes')]
    public function writesACodeOfAnyNotationAndCaseInOneText(
        string $text,
        string $code,
    ): void {
        self::assertSame($code, Code::from($text)->text());
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function nonCodes(): iterable
    {
        yield 'empty text' => [''];
        yield 'space between the parts' => ['de DE'];
        yield 'no part after a separator' => ['de_'];
        yield 'no part before a separator' => ['_DE'];
        yield 'two separators in a row' => ['de__DE'];
        yield 'digits first' => ['419'];
        yield 'encoding of a POSIX locale' => ['de_DE.UTF-8'];
        yield 'modifier of a POSIX locale' => ['sr_RS@latin'];
        yield 'markup' => ['de<b>'];
        yield 'line break after a code' => ["de_DE\n"];
        yield 'NUL byte after a code' => ["de_DE\0"];
        yield 'letter outside ASCII' => ["d\u{0435}"];
        yield 'null' => [null];
        yield 'integer' => [419];
        yield 'list of a code' => [['de_DE']];
    }

    #[Test]
    #[DataProvider('nonCodes')]
    public function givesNoCodeForAValueThatIsNoLocaleCode(mixed $value): void
    {
        self::assertNull(Code::tryFrom($value));
    }

    #[Test]
    public function refusesATextThatIsNoLocaleCode(): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException(
            'the text "de DE" is no locale code. a locale code is letters,'
            . ' then parts of letters and digits after "_" or "-",'
            . ' such as "de_DE".',
        ));

        Code::from('de DE');
    }

    #[Test]
    public function equalsACodeOfAnotherNotationAndCase(): void
    {
        $code = Code::from('pt-br');

        self::assertTrue($code->equals(Code::from('PT_BR')));
    }

    #[Test]
    public function givesTheLocaleOfWordPressWhereItHasTheCode(): void
    {
        $coreLocale = new Locale('pt_BR', isLoadedByWordPress: true);

        self::assertSame(
            $coreLocale,
            Code::from('pt-br')->localeGiven($coreLocale),
        );
    }

    /**
     * WordPress loads one locale alone for the request
     */
    #[Test]
    public function givesALocaleThatWordPressDidNotLoadForAnotherCode(
    ): void {
        self::assertEquals(
            new Locale('en_US', isLoadedByWordPress: false),
            Code::from('en_US')->localeGiven(
                new Locale('uk', isLoadedByWordPress: true),
            ),
        );
    }

    #[Test]
    public function differsFromTheCodeOfAnotherLocale(): void
    {
        $code = Code::from('de');

        self::assertFalse($code->equals(Code::from('de_DE')));
    }
}
