<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Infrastructure\Formatting;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Source\Domain\Formatting\Decimal;
use Polunich\Zminna\Source\Infrastructure\Formatting\IcuLocales;
use Polunich\Zminna\Source\Infrastructure\Formatting\IcuNumberingSystems;
use Polunich\Zminna\Source\Infrastructure\Formatting\IcuNumbers;
use Polunich\Zminna\Source\Infrastructure\Formatting\WordPressNumbers;
use Polunich\Zminna\Source\Infrastructure\WordPressFailureReports;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

/**
 * the data of ICU hold the locales of the tests, but for Aragonese, `arg`
 */
final class WordPressNumbersTest extends WordPressTestCase
{
    private string $translationLocale = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->translationLocale = \WP_Translation_Controller::get_instance()
            ->get_locale();
    }

    protected function tearDown(): void
    {
        \WP_Translation_Controller::get_instance()
            ->set_locale($this->translationLocale);
        remove_all_filters('gettext_default');
        $GLOBALS['wp_locale'] = new \WP_Locale();

        parent::tearDown();
    }

    /**
     * the texts that a translation has for the two separators of WordPress,
     * by the key of each, with the text of 1234567.50 in the locale.
     * a key without a text stands for one that the translation leaves out
     *
     * @return iterable<string, array{string, array<string, string>, string}>
     */
    public static function translations(): iterable
    {
        yield 'both separators' => [
            'de_DE',
            [
                'number_format_decimal_point' => ',',
                'number_format_thousands_sep' => '.',
            ],
            '1.234.567,50',
        ];
        yield 'a space, which WordPress keeps as an entity' => [
            'uk',
            [
                'number_format_decimal_point' => ',',
                'number_format_thousands_sep' => ' ',
            ],
            "1\u{A0}234\u{A0}567,50",
        ];
        yield 'separators other than those of the data of ICU' => [
            'de_CH',
            [
                'number_format_decimal_point' => '.',
                'number_format_thousands_sep' => "'",
            ],
            "1'234'567.50",
        ];
        yield 'the decimal point alone' => [
            'pl_PL',
            ['number_format_decimal_point' => ','],
            "1\u{A0}234\u{A0}567,50",
        ];
        yield 'the separator of thousands alone' => [
            'hr',
            ['number_format_thousands_sep' => '.'],
            '1.234.567,50',
        ];
        yield 'a space alone, which WordPress keeps as an entity' => [
            'uk',
            ['number_format_thousands_sep' => ' '],
            "1\u{A0}234\u{A0}567,50",
        ];
        yield 'neither' => ['id_ID', [], '1.234.567,50'];
        yield 'neither, in the locale of the defaults' => [
            'en_US',
            [],
            '1,234,567.50',
        ];
        yield 'one sign for both' => [
            'sw',
            [
                'number_format_decimal_point' => '.',
                'number_format_thousands_sep' => '.',
            ],
            '1,234,567.50',
        ];
        yield 'words in place of the signs' => [
            'ceb',
            [
                'number_format_decimal_point' => 'numero_pormat_decimal_point',
                'number_format_thousands_sep' => 'numero_pormat_thousands_sep',
            ],
            '1,234,567.50',
        ];
        yield 'neither, in a locale with digits of its own' => [
            'fa_IR',
            [],
            '1,234,567.50',
        ];
        yield 'neither, outside the data of ICU' => ['arg', [], '1,234,567.50'];
        yield 'the decimal point alone, outside the data of ICU' => [
            'arg',
            ['number_format_decimal_point' => ','],
            '1,234,567,50',
        ];
    }

    /**
     * @param array<string, string> $translations
     */
    #[Test]
    #[RequiresPhpExtension('intl')]
    #[DataProvider('translations')]
    public function writesANumberWithTheSeparatorsOfTheTranslationOrOfIcu(
        string $locale,
        array $translations,
        string $text,
    ): void {
        self::translateWordPress($locale, $translations);

        self::assertSame(
            $text,
            self::numbers()->numberText(new Decimal('1234567.50')),
        );
    }

    /**
     * Polish groups a number from five digits
     */
    #[Test]
    #[RequiresPhpExtension('intl')]
    public function groupsAsTheLocaleDoesWithTheSeparatorsOfIcu(): void
    {
        self::translateWordPress('pl_PL', []);

        self::assertSame(
            '-1234,5',
            self::numbers()->numberText(new Decimal('-1234.5')),
        );
    }

    #[Test]
    public function writesANumberWithTheSeparatorsOfWordPressWithoutIntl(
    ): void {
        self::skipWithIntl();
        self::translateWordPress('id_ID', []);

        self::assertSame(
            '1,234,567.50',
            self::numbers()->numberText(new Decimal('1234567.50')),
        );
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function separatorsOfTheSite(): iterable
    {
        yield 'thousands' => ['thousands_sep', '&thinsp;', "1\u{2009}234.5"];
        yield 'decimal point' => ['decimal_point', '&middot;', "1,234\u{B7}5"];
    }

    /**
     * a plugin sets a separator in `$wp_locale`,
     * also in a locale whose translation has none
     */
    #[Test]
    #[DataProvider('separatorsOfTheSite')]
    public function writesASeparatorThatCodeOfTheSiteSets(
        string $name,
        string $separator,
        string $text,
    ): void {
        self::translateWordPress('id_ID', []);
        $locale = $GLOBALS['wp_locale'];
        self::assertInstanceOf(\WP_Locale::class, $locale);
        $locale->number_format[$name] = $separator;

        self::assertSame(
            $text,
            self::numbers()->numberText(new Decimal('1234.5')),
        );
    }

    #[Test]
    #[RequiresPhpExtension('intl')]
    public function givesTheFilterOfWordPressANumberOfIcuAsWell(): void
    {
        self::translateWordPress('id_ID', []);
        $givenArguments = [];
        add_filter(
            'number_format_i18n',
            static function (mixed ...$arguments) use (
                &$givenArguments,
            ): string {
                $givenArguments[] = $arguments;

                return 'filtered';
            },
            10,
            3,
        );

        $text = self::numbers()->numberText(new Decimal('1234.50'));

        self::assertSame('filtered', $text);
        self::assertSame([['1.234,50', 1234.5, 2]], $givenArguments);
    }

    /**
     * has WordPress give the translation of the locale with these texts,
     * and read the separators from it
     *
     * @param array<string, string> $translations
     */
    private static function translateWordPress(
        string $locale,
        array $translations,
    ): void {
        \WP_Translation_Controller::get_instance()->set_locale($locale);
        add_filter(
            'gettext_default',
            static fn(string $translation, string $text): string
                => $translations[$text] ?? $translation,
            10,
            2,
        );
        $GLOBALS['wp_locale'] = new \WP_Locale();
    }

    private static function numbers(): WordPressNumbers
    {
        return new WordPressNumbers(
            new IcuLocales(),
            new IcuNumbers(
                new IcuNumberingSystems(new WordPressFailureReports()),
            ),
            self::coreLocale(),
        );
    }
}
