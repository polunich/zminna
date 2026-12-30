<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Infrastructure\Formatting;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Domain\PageLocale;
use Polunich\Zminna\Source\Domain\Description\Choice;
use Polunich\Zminna\Source\Domain\Description\Parameter;
use Polunich\Zminna\Source\Domain\Formatting\Decimal;
use Polunich\Zminna\Source\Domain\Formatting\Formatting;
use Polunich\Zminna\Source\Domain\Lookup\Reason;
use Polunich\Zminna\Source\Domain\Lookup\Result;
use Polunich\Zminna\Source\Infrastructure\Formatting\DecimalFormatter;
use Polunich\Zminna\Source\Infrastructure\Formatting\IcuLocales;
use Polunich\Zminna\Source\Infrastructure\Formatting\IcuNumberingSystems;
use Polunich\Zminna\Source\Infrastructure\Formatting\IcuNumbers;
use Polunich\Zminna\Source\Infrastructure\Formatting\WordPressNumbers;
use Polunich\Zminna\Source\Infrastructure\WordPressFailureReports;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

final class DecimalFormatterTest extends WordPressTestCase
{
    /**
     * the separators of the translation before the test
     *
     * @var array<mixed>
     */
    private array $separators = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->separators = self::locale()->number_format;
    }

    protected function tearDown(): void
    {
        self::locale()->number_format = $this->separators;

        parent::tearDown();
    }

    #[Test]
    public function describesItselfAsTheFormatterOfNumbers(): void
    {
        $formatter = self::formatter();
        $description = $formatter->description();

        self::assertSame('number', $formatter->name());
        self::assertSame([Decimal::class], $formatter->types());
        self::assertSame('number', $description->label());
        self::assertSame(
            ['decimals' => null, 'rounding_mode' => [
                'half_away_from_zero',
                'half_towards_zero',
                'half_even',
                'half_odd',
            ]],
            self::choiceValues($description->parameters()),
        );
    }

    /**
     * @return iterable<string, array{
     *     string|Decimal,
     *     array<string, string>,
     *     string,
     * }>
     */
    public static function numbers(): iterable
    {
        yield 'digits of the number' => [
            new Decimal('1234567.5'),
            [],
            '1,234,567.5',
        ];
        yield 'negative' => [new Decimal('-1234.5'), [], '-1,234.5'];
        yield 'small' => [new Decimal('12'), [], '12'];
        yield 'decimal as text' => ['1234.5', [], '1,234.5'];
        yield 'fewer digits' => [
            new Decimal('2.345'),
            ['decimals' => '2'],
            '2.35',
        ];
        yield 'more digits' => [new Decimal('2'), ['decimals' => '2'], '2.00'];
        yield 'no digits' => [
            new Decimal('1234.5'),
            ['decimals' => '0'],
            '1,235',
        ];
        yield 'half to an even digit' => [
            new Decimal('2.345'),
            ['decimals' => '2', 'rounding_mode' => 'half_even'],
            '2.34',
        ];
        yield 'more digits than a float holds' => [
            new Decimal('12345678901234567890.5'),
            [],
            '12,345,678,901,234,567,890.5',
        ];
        yield 'the most digits' => [
            new Decimal('1'),
            ['decimals' => '100'],
            '1.' . str_repeat('0', 100),
        ];
    }

    /**
     * @param array<string, string> $arguments
     */
    #[Test]
    #[DataProvider('numbers')]
    public function formatsANumberInEnglishThroughWordPress(
        string|Decimal $value,
        array $arguments,
        string $text,
    ): void {
        $result = self::formatter()->format(
            new Formatting(
                $value,
                $arguments,
                new PageLocale(
                    Locale::fromIdentifier('en-US'),
                    isLoadedByWordPress: true,
                ),
            ),
        );

        self::assertSame($text, $result->value());
    }

    /**
     * @param array<string, string> $arguments
     */
    #[Test]
    #[RequiresPhpExtension('intl')]
    #[DataProvider('numbers')]
    public function formatsANumberInEnglishThroughIcu(
        string|Decimal $value,
        array $arguments,
        string $text,
    ): void {
        $result = self::formatter()->format(
            new Formatting(
                $value,
                $arguments,
                new PageLocale(
                    Locale::fromIdentifier('en-US'),
                    isLoadedByWordPress: false,
                ),
            ),
        );

        self::assertSame($text, $result->value());
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function localeNumbers(): iterable
    {
        yield 'separators of Ukrainian' => [
            'uk',
            '-1234567.5',
            "-1\u{00A0}234\u{00A0}567,5",
        ];
        yield 'digits and minus sign of Arabic in Egypt' => [
            'ar-EG',
            '-1234.25',
            "\u{061C}-\u{0661}\u{066C}\u{0662}\u{0663}\u{0664}\u{066B}"
                . "\u{0662}\u{0665}",
        ];
        yield 'digits of the numbering system that the locale names' => [
            'ja-JP-u-nu-hanidec',
            '-1234567890.50',
            "-\u{4E00},\u{4E8C}\u{4E09}\u{56DB},\u{4E94}\u{516D}\u{4E03},"
                . "\u{516B}\u{4E5D}\u{3007}.\u{4E94}\u{3007}",
        ];
        yield 'groups of India' => ['en-IN', '1234567', '12,34,567'];
        yield 'variant of a locale of the data' => [
            'de-DE-formal',
            '1234.5',
            '1.234,5',
        ];
        yield 'integer above every one of 64 bits' => [
            'en-IN',
            '9999999999999999999',
            '99,99,99,99,99,99,99,99,999',
        ];
        yield 'integer of twenty digits' => [
            'en-IN',
            '12345678901234567890.5',
            '1,23,45,67,89,01,23,45,67,890.5',
        ];
        yield 'locale without groups' => [
            'en-US-posix',
            '12345678901234567890.5',
            '12345678901234567890.5',
        ];
        yield 'four digits in a locale that groups from five' => [
            'pl-PL',
            '1234.5',
            '1234,5',
        ];
        yield 'five digits in a locale that groups from five' => [
            'pl-PL',
            '12345',
            "12\u{00A0}345",
        ];
        yield 'negative four digits in a locale that groups from five' => [
            'es',
            '-1234',
            '-1234',
        ];
        yield 'five digits in a locale that groups from six' => [
            'ee',
            '12345',
            '12345',
        ];
        yield 'six digits in a locale that groups from six' => [
            'ee',
            '123456',
            '123,456',
        ];
        yield 'separators of its own under a parent that groups from five' => [
            'it-CH',
            '1234',
            '1234',
        ];
        yield 'five digits under a parent that groups from five' => [
            'it-CH',
            '12345',
            "12\u{2019}345",
        ];
        yield 'parent that groups from four, no shorter form of the locale' => [
            'es-MX',
            '1234',
            '1,234',
        ];
        yield 'parent that groups from five, no shorter form of the locale' => [
            'pt-CH',
            '1234',
            '1234',
        ];
    }

    #[Test]
    #[RequiresPhpExtension('intl')]
    #[DataProvider('localeNumbers')]
    public function formatsANumberInTheDataOfIcu(
        string $identifier,
        string $decimal,
        string $text,
    ): void {
        $reports = self::reportsOf('wp_trigger_error_run');

        $result = self::formatter()->format(
            new Formatting(
                new Decimal($decimal),
                [],
                new PageLocale(
                    Locale::fromIdentifier($identifier),
                    isLoadedByWordPress: false,
                ),
            ),
        );

        self::assertSame($text, $result->value());
        self::assertSame([], $reports->calls);
    }

    #[Test]
    public function formatsWithTheTranslationWhereWordPressTranslatesTheLocale(
    ): void {
        self::locale()->number_format = [
            'thousands_sep' => '_',
            'decimal_point' => ':',
        ];

        $result = self::formatter()->format(
            new Formatting(
                new Decimal('1234.5'),
                [],
                new PageLocale(
                    Locale::fromIdentifier('uk'),
                    isLoadedByWordPress: true,
                ),
            ),
        );

        self::assertSame('1_234:5', $result->value());
    }

    /**
     * WordPress keeps a space between the thousands as `&nbsp;`,
     * and gives its filter the entity
     */
    #[Test]
    public function givesTheSeparatorsOfTheTranslationAsText(): void
    {
        self::locale()->number_format = [
            'thousands_sep' => '&nbsp;',
            'decimal_point' => '&#8218;',
        ];
        $givenTexts = [];
        add_filter(
            'number_format_i18n',
            static function (string $text) use (&$givenTexts): string {
                $givenTexts[] = $text;

                return $text;
            },
        );

        $result = self::formatter()->format(
            new Formatting(
                new Decimal('1234567.5'),
                [],
                new PageLocale(
                    Locale::fromIdentifier('uk'),
                    isLoadedByWordPress: true,
                ),
            ),
        );

        self::assertSame("1\u{A0}234\u{A0}567\u{201A}5", $result->value());
        self::assertSame(['1&nbsp;234&nbsp;567&#8218;5'], $givenTexts);
    }

    #[Test]
    #[RequiresPhpExtension('intl')]
    public function formatsWithTheTranslationOfWordPressWithoutDataAndReports(
    ): void {
        $formatter = self::formatter();
        $reports = self::reportsOf('wp_trigger_error_run');

        $errors = self::triggeredErrors(
            static function () use ($formatter): void {
                $formatter->format(
                    new Formatting(
                        new Decimal('1'),
                        [],
                        new PageLocale(
                            Locale::fromIdentifier('arg-ES'),
                            isLoadedByWordPress: false,
                        ),
                    ),
                );
            },
        );
        $result = $formatter->format(
            new Formatting(
                new Decimal('1234.5'),
                [],
                new PageLocale(
                    Locale::fromIdentifier('arg-ES'),
                    isLoadedByWordPress: false,
                ),
            ),
        );

        self::assertSame('1,234.5', $result->value());
        self::assertCount(1, $errors);
        self::assertSame(E_USER_NOTICE, $errors[0]['level']);
        self::assertStringEndsWith(
            '(): numbers, dates and times in the locale arg-ES'
                . ' show as in the locale en-US,'
                . ' since WordPress did not load arg-ES for the request'
                . ' and the data of ICU of the extension intl do not hold'
                . ' it. a version of ICU that holds the locale shows them in'
                . ' the locale, and so does a translation of WordPress in it'
                . ' where determine_locale() gives the locale.',
            $errors[0]['message'],
        );
        self::assertCount(1, $reports->calls);
    }

    #[Test]
    public function formatsWithTheTranslationOfWordPressWithoutIntlAndReports(
    ): void {
        self::skipWithIntl();
        $formatter = self::formatter();
        $result = null;

        $errors = self::triggeredErrors(
            static function () use ($formatter, &$result): void {
                $result = $formatter->format(new Formatting(
                    new Decimal('1234.5'),
                    [],
                    new PageLocale(
                        Locale::fromIdentifier('de-DE'),
                        isLoadedByWordPress: false,
                    ),
                ));
            },
        );

        self::assertInstanceOf(Result::class, $result);
        self::assertSame('1,234.5', $result->value());
        self::assertSame([E_USER_NOTICE], array_column($errors, 'level'));
        self::assertStringEndsWith(
            '(): numbers, dates and times in the locale de-DE'
                . ' show as in the locale en-US,'
                . ' since WordPress did not load de-DE for the request'
                . ' and the extension intl, which holds the data of locales,'
                . ' is not loaded. load the extension intl.',
            $errors[0]['message'],
        );
    }

    #[Test]
    public function formatsWithTheSeparatorsOfWordPressWithoutATranslation(
    ): void {
        $locale = $GLOBALS['wp_locale'];
        unset($GLOBALS['wp_locale']);

        try {
            $result = self::formatter()->format(
                new Formatting(
                    new Decimal('1234.5'),
                    [],
                    new PageLocale(
                        Locale::fromIdentifier('en-US'),
                        isLoadedByWordPress: true,
                    ),
                ),
            );
        } finally {
            $GLOBALS['wp_locale'] = $locale;
        }

        self::assertSame('1,234.5', $result->value());
    }

    #[Test]
    public function givesTheFilterOfWordPressTheTextTheNumberAndItsDigits(
    ): void {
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

        $result = self::formatter()->format(new Formatting(
            new Decimal('1234.567'),
            ['decimals' => '2'],
            new PageLocale(
                Locale::fromIdentifier('en-US'),
                isLoadedByWordPress: true,
            ),
        ));

        self::assertSame('filtered', $result->value());
        self::assertSame([['1,234.57', 1234.57, 2]], $givenArguments);
    }

    #[Test]
    public function keepsTheTextWhenTheFilterOfWordPressGivesNoString(): void
    {
        add_filter('number_format_i18n', static fn(): int => 5);

        $result = self::formatter()->format(
            new Formatting(
                new Decimal('1234.5'),
                [],
                new PageLocale(
                    Locale::fromIdentifier('en-US'),
                    isLoadedByWordPress: true,
                ),
            ),
        );

        self::assertSame('1,234.5', $result->value());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function wrongDecimals(): iterable
    {
        yield 'leading zero' => ['02'];
        yield 'letters' => ['two'];
        yield 'more than the most' => ['101'];
        yield 'four digits' => ['1000'];
    }

    #[Test]
    #[DataProvider('wrongDecimals')]
    public function givesArgumentsInvalidForDecimalsThatAreNoCount(
        string $decimals,
    ): void {
        $result = self::formatter()->format(
            new Formatting(new Decimal('1.5'), ['decimals' => $decimals]),
        );

        self::assertSame(Reason::ArgumentsInvalid, $result->reason());
    }

    /**
     * a locale whose numbering system has no digits or is unknown to ICU,
     * the text of `-1234567.50` in the default digits of the locale,
     * which are the Arabic-Indic ones in `ar-EG`,
     * and the locale without the system
     *
     * @return iterable<string, array{string, string, string}>
     */
    public static function localesWhoseNumberingSystemFallsBack(): iterable
    {
        yield 'Japanese numerals' => [
            'ja-JP-u-nu-jpan',
            '-1,234,567.50',
            'ja-JP',
        ];
        yield 'Roman numerals beside another keyword' => [
            'de-DE-u-ca-gregory-nu-roman',
            '-1.234.567,50',
            'de-DE-u-ca-gregory',
        ];
        yield 'system that ICU does not know' => [
            'ar-EG-u-nu-zzzz',
            "\u{061C}-\u{0661}\u{066C}\u{0662}\u{0663}\u{0664}\u{066C}"
                . "\u{0665}\u{0666}\u{0667}\u{066B}\u{0665}\u{0660}",
            'ar-EG',
        ];
    }

    #[Test]
    #[RequiresPhpExtension('intl')]
    #[DataProvider('localesWhoseNumberingSystemFallsBack')]
    public function formatsANumberInTheDefaultDigitsOfTheLocaleAndReports(
        string $identifier,
        string $text,
        string $defaultIdentifier,
    ): void {
        $reports = self::reportsOf('wp_trigger_error_run');
        $formatter = self::formatter();
        $formatting = new Formatting(
            new Decimal('-1234567.50'),
            [],
            new PageLocale(
                Locale::fromIdentifier($identifier),
                isLoadedByWordPress: false,
            ),
        );
        $texts = [];

        self::triggeredErrors(
            static function () use ($formatter, $formatting, &$texts): void {
                $texts[] = $formatter->format($formatting)->value();
                $texts[] = $formatter->format($formatting)->value();
            },
        );

        self::assertSame([$text, $text], $texts);
        self::assertSame(
            [[
                IcuNumberingSystems::class . '::numberLocale',
                "the keyword nu of the locale {$identifier} names a numbering"
                    . ' system that has no digits, such as Roman numerals, or'
                    . ' that the extension intl does not know, so numbers and'
                    . " money show as in the locale {$defaultIdentifier};"
                    . ' dates do too where intl does not know the system. name'
                    . ' a numbering system with digits, such as latn.',
                E_USER_NOTICE,
            ]],
            $reports->calls,
        );
    }

    /**
     * @return iterable<string, array{string|object}>
     */
    public static function nonNumbers(): iterable
    {
        yield 'text' => ['twelve'];
        yield 'comma' => ['1,5'];
        yield 'date' => [new \DateTimeImmutable('2026-01-01')];
    }

    #[Test]
    #[DataProvider('nonNumbers')]
    public function givesValueNotFormattedForANonNumber(
        string|object $value,
    ): void {
        $result = self::formatter()->format(
            new Formatting($value),
        );

        self::assertSame(Reason::ValueNotFormatted, $result->reason());
    }

    /**
     * the callbacks of `number_format_i18n` expect a number
     * in the locale that WordPress loaded, which this one is not in
     */
    #[Test]
    #[RequiresPhpExtension('intl')]
    public function appliesNoFilterOfWordPressToTheDataOfIcu(): void
    {
        add_filter('number_format_i18n', static fn(): string => 'filtered');

        $result = self::formatter()->format(
            new Formatting(
                new Decimal('1234.5'),
                [],
                new PageLocale(
                    Locale::fromIdentifier('en-US'),
                    isLoadedByWordPress: false,
                ),
            ),
        );

        self::assertSame('1,234.5', $result->value());
    }

    /**
     * @return iterable<string, array{PageLocale, bool}>
     */
    public static function localesOfTheText(): iterable
    {
        yield 'loaded by WordPress' => [
            new PageLocale(
                Locale::fromIdentifier('arg'),
                isLoadedByWordPress: true,
            ),
            true,
        ];
        yield 'of the data of ICU' => [
            new PageLocale(
                Locale::fromIdentifier('de-DE'),
                isLoadedByWordPress: false,
            ),
            true,
        ];
        yield 'of neither' => [
            new PageLocale(
                Locale::fromIdentifier('arg'),
                isLoadedByWordPress: false,
            ),
            false,
        ];
    }

    /**
     * a text that fell back to the locale of WordPress
     * is not in the one that was asked for
     */
    #[Test]
    #[RequiresPhpExtension('intl')]
    #[DataProvider('localesOfTheText')]
    public function tellsWhetherItsTextIsInTheLocale(
        PageLocale $pageLocale,
        bool $isLocalized,
    ): void {
        $formatter = self::formatter();
        $result = null;

        self::triggeredErrors(
            static function () use (
                $formatter,
                $pageLocale,
                &$result,
            ): void {
                $result = $formatter
                    ->format(new Formatting('1234.5', [], $pageLocale));
            },
        );

        self::assertInstanceOf(Result::class, $result);
        self::assertSame($isLocalized, $result->isLocalized());
    }

    private static function formatter(): DecimalFormatter
    {
        $icuLocales = new IcuLocales();
        $icuNumbers = new IcuNumbers(
            new IcuNumberingSystems(new WordPressFailureReports()),
        );
        $coreLocale = self::coreLocale();

        return new DecimalFormatter(
            $icuLocales,
            $icuNumbers,
            new WordPressNumbers($icuLocales, $icuNumbers, $coreLocale),
            $coreLocale,
            new WordPressFailureReports(),
        );
    }

    private static function locale(): \WP_Locale
    {
        $locale = $GLOBALS['wp_locale'] ?? null;
        self::assertInstanceOf(\WP_Locale::class, $locale);

        return $locale;
    }

    /**
     * the values of the choices of each parameter, by its name,
     * or null for a parameter without choices
     *
     * @param list<Parameter> $parameters
     *
     * @return array<string, list<string>|null>
     */
    private static function choiceValues(array $parameters): array
    {
        $values = [];

        foreach ($parameters as $parameter) {
            $choices = $parameter->choices();

            if ($choices === null) {
                $values[$parameter->name()] = null;

                continue;
            }

            $values[$parameter->name()] = array_map(
                static fn(Choice $choice): string => $choice->value(),
                $choices,
            );
        }

        return $values;
    }
}
