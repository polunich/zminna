<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Infrastructure\Formatting;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Domain\PageLocale;
use Polunich\Zminna\Source\Domain\Description\Parameter;
use Polunich\Zminna\Source\Domain\Formatting\Decimal;
use Polunich\Zminna\Source\Domain\Formatting\Formatting;
use Polunich\Zminna\Source\Domain\Formatting\Money;
use Polunich\Zminna\Source\Domain\Lookup\Reason;
use Polunich\Zminna\Source\Domain\Lookup\Result;
use Polunich\Zminna\Source\Infrastructure\Formatting\CurrencyFormatter;
use Polunich\Zminna\Source\Infrastructure\Formatting\DecimalFormatter;
use Polunich\Zminna\Source\Infrastructure\Formatting\IcuLocales;
use Polunich\Zminna\Source\Infrastructure\Formatting\IcuNumberingSystems;
use Polunich\Zminna\Source\Infrastructure\Formatting\IcuNumbers;
use Polunich\Zminna\Source\Infrastructure\Formatting\WordPressNumbers;
use Polunich\Zminna\Source\Infrastructure\WordPressFailureReports;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

/**
 * the data of ICU hold each locale of the tests or a more general one,
 * but for those of Aragonese: `arg`, which WordPress translates, and `arg-ES`
 */
final class CurrencyFormatterTest extends WordPressTestCase
{
    #[Test]
    public function describesItselfAsTheFormatterOfMoney(): void
    {
        $formatter = self::formatter();

        self::assertSame('currency', $formatter->name());
        self::assertSame([Money::class], $formatter->types());
        self::assertSame('currency', $formatter->description()->label());
        self::assertSame(
            ['currency', 'decimals', 'rounding_mode'],
            array_map(
                static fn(Parameter $parameter): string => $parameter->name(),
                $formatter->description()->parameters(),
            ),
        );
    }

    /**
     * @return iterable<string, array{
     *     string|Money,
     *     array<string, string>,
     *     string,
     *     string,
     * }>
     */
    public static function amounts(): iterable
    {
        yield 'digits of the dollar' => [
            self::money('1234.5', 'USD'),
            [],
            'en-US',
            '$1,234.50',
        ];
        yield 'currency symbol and separators of Ukrainian' => [
            self::money('1234.5', 'UAH'),
            [],
            'uk',
            "1\u{00A0}234,50\u{00A0}\u{20B4}",
        ];
        yield 'digits of the numbering system that the locale names' => [
            self::money('1234.5', 'USD'),
            [],
            'ja-JP-u-nu-hanidec',
            "\$\u{4E00},\u{4E8C}\u{4E09}\u{56DB}.\u{4E94}\u{3007}",
        ];
        yield 'no digits of the yen' => [
            self::money('1234.5', 'JPY'),
            [],
            'en-US',
            "\u{00A5}1,235",
        ];
        yield 'half away from zero, not to an even digit' => [
            self::money('2.345', 'USD'),
            [],
            'en-US',
            '$2.35',
        ];
        yield 'half to an even digit' => [
            self::money('2.345', 'USD'),
            ['rounding_mode' => 'half_even'],
            'en-US',
            '$2.34',
        ];
        yield 'fewer digits' => [
            self::money('2.345', 'USD'),
            ['decimals' => '1'],
            'en-US',
            '$2.3',
        ];
        yield 'amount as text with its currency' => [
            '1234.5',
            ['currency' => 'EUR'],
            'de-DE',
            "1.234,50\u{00A0}\u{20AC}",
        ];
        yield 'variant of a locale of the data' => [
            self::money('1234.5', 'EUR'),
            [],
            'de-DE-formal',
            "1.234,50\u{00A0}\u{20AC}",
        ];
        yield 'digits of the yen in a locale that names the dollar' => [
            self::money('1234.5', 'JPY'),
            [],
            'en-US-u-cu-usd',
            "\u{00A5}1,235",
        ];
        yield 'four digits in a locale that groups from five' => [
            self::money('1234.5', 'EUR'),
            [],
            'es-ES',
            "1234,50\u{00A0}\u{20AC}",
        ];
        yield 'five digits in a locale that groups from five' => [
            self::money('12345.5', 'EUR'),
            [],
            'es-ES',
            "12.345,50\u{00A0}\u{20AC}",
        ];
        yield 'integer that a float rounds to its neighbor' => [
            self::money('9007199254740993', 'USD'),
            ['decimals' => '0'],
            'en-US',
            '$9,007,199,254,740,993',
        ];
        yield 'more digits than a float holds' => [
            self::money('12345678901234567.5', 'USD'),
            [],
            'en-US',
            '$12,345,678,901,234,567.50',
        ];
        yield 'negative amount' => [
            self::money('-1234.5', 'USD'),
            [],
            'en-US',
            '-$1,234.50',
        ];
        yield 'code beside the digits' => [
            self::money('-1234.5', 'AED'),
            [],
            'en-US',
            "-AED\u{00A0}1,234.50",
        ];
        yield 'groups of India' => [
            self::money('1234567.5', 'INR'),
            [],
            'en-IN',
            "\u{20B9}12,34,567.50",
        ];
        yield 'digits of Bengali' => [
            self::money('1234.5', 'BDT'),
            [],
            'bn-BD',
            "\u{09E7},\u{09E8}\u{09E9}\u{09EA}.\u{09EB}\u{09E6}\u{09F3}",
        ];
        yield 'decimal point for money alone' => [
            self::money('1234.5', 'CHF'),
            [],
            'fr-CH',
            "1\u{202F}234.50\u{00A0}CHF",
        ];
        yield 'separator of thousands for money alone' => [
            self::money('1234.5', 'EUR'),
            [],
            'de-AT',
            "\u{20AC}\u{00A0}1.234,50",
        ];
    }

    /**
     * @param array<string, string> $arguments
     */
    #[Test]
    #[RequiresPhpExtension('intl')]
    #[DataProvider('amounts')]
    public function formatsMoneyThroughIntlInALocaleOfItsData(
        string|Money $value,
        array $arguments,
        string $identifier,
        string $text,
    ): void {
        $reports = self::reportsOf('wp_trigger_error_run');

        $result = self::formatter()->format(
            new Formatting(
                $value,
                $arguments,
                new PageLocale(
                    Locale::fromIdentifier($identifier),
                    isLoadedByWordPress: false,
                ),
            ),
        );

        self::assertSame($text, $result->value());
        self::assertSame([], $reports->calls);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function localesWhoseNumberingSystemFallsBack(): iterable
    {
        yield 'Japanese numerals' => ['ja-JP-u-nu-jpan'];
        yield 'system that ICU does not know' => ['ja-JP-u-nu-zzzz'];
    }

    #[Test]
    #[RequiresPhpExtension('intl')]
    #[DataProvider('localesWhoseNumberingSystemFallsBack')]
    public function formatsMoneyInTheDefaultDigitsOfTheLocaleAndReports(
        string $identifier,
    ): void {
        $reports = self::reportsOf('wp_trigger_error_run');
        $formatter = self::formatter();
        $texts = [];

        self::triggeredErrors(
            static function () use ($formatter, $identifier, &$texts): void {
                $texts[] = $formatter->format(new Formatting(
                    self::money('1234.5', 'USD'),
                    [],
                    new PageLocale(
                        Locale::fromIdentifier($identifier),
                        isLoadedByWordPress: false,
                    ),
                ))->value();
            },
        );

        self::assertSame(['$1,234.50'], $texts);
        self::assertSame(
            [IcuNumberingSystems::class . '::numberLocale'],
            array_column($reports->calls, 0),
        );
    }

    /**
     * the separators are those of the translation of WordPress,
     * which groups by three digits in every locale
     *
     * @return iterable<string, array{string, Money, string}>
     */
    public static function amountsOfThePage(): iterable
    {
        yield 'four digits in a locale that groups from five' => [
            'es-ES',
            self::money('1234.5', 'EUR'),
            "1.234,50\u{00A0}\u{20AC}",
        ];
        yield 'negative amount' => [
            'es-ES',
            self::money('-1234.5', 'EUR'),
            "-1.234,50\u{00A0}\u{20AC}",
        ];
        yield 'groups of India' => [
            'hi-IN',
            self::money('1234567.5', 'INR'),
            "\u{20B9}1.234.567,50",
        ];
        yield 'locale with digits of its own' => [
            'bn-BD',
            self::money('1234.5', 'BDT'),
            "1.234,50\u{09F3}",
        ];
        yield 'pattern of the digits that WordPress writes' => [
            'fa-IR',
            self::money('1234.5', 'USD'),
            "\u{200E}$\u{00A0}1.234,50",
        ];
    }

    #[Test]
    #[RequiresPhpExtension('intl')]
    #[DataProvider('amountsOfThePage')]
    public function putsTheNumberOfThePageIntoMoneyWhereWordPressLoadedTheLocale(
        string $identifier,
        Money $money,
        string $text,
    ): void {
        $wordPressLocale = $GLOBALS['wp_locale'];
        self::assertInstanceOf(\WP_Locale::class, $wordPressLocale);
        $separators = $wordPressLocale->number_format;
        $wordPressLocale->number_format = [
            'thousands_sep' => '.',
            'decimal_point' => ',',
        ];

        try {
            $result = self::formatter()->format(new Formatting(
                $money,
                [],
                new PageLocale(
                    Locale::fromIdentifier($identifier),
                    isLoadedByWordPress: true,
                ),
            ));
        } finally {
            $wordPressLocale->number_format = $separators;
        }

        self::assertSame($text, $result->value());
    }

    /**
     * the pattern of the currency has the sign,
     * so the filter gets the number without it
     */
    #[Test]
    #[RequiresPhpExtension('intl')]
    public function passesTheNumberOfMoneyThroughTheFilterOfWordPress(): void
    {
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
            self::money('-1234.5', 'USD'),
            [],
            new PageLocale(
                Locale::fromIdentifier('en-US'),
                isLoadedByWordPress: true,
            ),
        ));

        self::assertSame('-$filtered', $result->value());
        self::assertSame([['1,234.50', 1234.5, 2]], $givenArguments);
    }

    #[Test]
    #[RequiresPhpExtension('intl')]
    public function formatsMoneyAsTheNumberAndTheCodeInALocaleOutsideItsData(
    ): void {
        $formatter = self::formatter();
        $reports = self::reportsOf('wp_trigger_error_run');

        $errors = self::triggeredErrors(
            static function () use ($formatter): void {
                $formatter->format(new Formatting(
                    self::money('1234.5', 'EUR'),
                    [],
                    new PageLocale(
                        Locale::fromIdentifier('arg-ES'),
                        isLoadedByWordPress: true,
                    ),
                ));
            },
        );
        $result = $formatter->format(new Formatting(
            self::money('2.345', 'EUR'),
            ['decimals' => '2'],
            new PageLocale(
                Locale::fromIdentifier('arg-ES'),
                isLoadedByWordPress: true,
            ),
        ));

        self::assertSame("2.35\u{00A0}EUR", $result->value());
        self::assertCount(1, $reports->calls);
        self::assertSame(
            CurrencyFormatter::class . '::format',
            $reports->calls[0][0],
        );
        self::assertSame(
            [[
                'level' => E_USER_NOTICE,
                'message' => CurrencyFormatter::class . '::format(): money in'
                    . ' the locale arg-ES shows as the number and the code of'
                    . ' its currency, since the data of ICU of the extension'
                    . ' intl do not hold the locale. a version of ICU that'
                    . ' holds the locale shows the currency symbol.',
            ]],
            $errors,
        );
    }

    #[Test]
    public function formatsMoneyAsTheNumberAndTheCodeWithoutIntl(): void
    {
        self::skipWithIntl();
        $formatter = self::formatter();
        $result = null;

        $errors = self::triggeredErrors(
            static function () use ($formatter, &$result): void {
                $result = $formatter->format(new Formatting(
                    self::money('1234.5', 'EUR'),
                    [],
                    new PageLocale(
                        Locale::fromIdentifier('de-DE'),
                        isLoadedByWordPress: true,
                    ),
                ));
            },
        );

        self::assertInstanceOf(Result::class, $result);
        self::assertSame("1,234.5\u{00A0}EUR", $result->value());
        self::assertSame(
            [[
                'level' => E_USER_NOTICE,
                'message' => CurrencyFormatter::class . '::format(): money in'
                    . ' the locale de-DE shows as the number and the code of'
                    . ' its currency, since the extension intl, which holds'
                    . ' the currency symbols, is not loaded. load the'
                    . ' extension intl.',
            ]],
            $errors,
        );
    }

    /**
     * WordPress did not load `arg` for the request either,
     * so the number falls back as well, and each fallback is reported
     */
    #[Test]
    public function reportsTheNumberOfMoneyOutsideBothTranslationAndData(
    ): void {
        $formatter = self::formatter();
        $result = null;

        $errors = self::triggeredErrors(
            static function () use ($formatter, &$result): void {
                $result = $formatter->format(new Formatting(
                    self::money('1234.5', 'EUR'),
                    [],
                    new PageLocale(
                        Locale::fromIdentifier('arg'),
                        isLoadedByWordPress: false,
                    ),
                ));
            },
        );

        self::assertInstanceOf(Result::class, $result);
        self::assertSame("1,234.5\u{00A0}EUR", $result->value());
        self::assertSame(
            [E_USER_NOTICE, E_USER_NOTICE],
            array_column($errors, 'level'),
        );
        self::assertStringContainsString(
            'money in the locale arg shows as the number and the code',
            $errors[0]['message'],
        );
        self::assertStringContainsString(
            'numbers, dates and times in the locale arg show as in the locale'
                . ' en-US',
            $errors[1]['message'],
        );
    }

    /**
     * @return iterable<string, array{string|object, array<string, string>}>
     */
    public static function wrongArguments(): iterable
    {
        yield 'money with a currency' => [
            self::money('1', 'USD'),
            ['currency' => 'EUR'],
        ];
        yield 'text without a currency' => ['1', []];
        yield 'code that is no currency' => ['1', ['currency' => 'eur']];
        yield 'decimals that are no count' => [
            self::money('1', 'USD'),
            ['decimals' => '-1'],
        ];
    }

    /**
     * @param array<string, string> $arguments
     */
    #[Test]
    #[RequiresPhpExtension('intl')]
    #[DataProvider('wrongArguments')]
    public function givesArgumentsInvalidForAMissingOrWrongArgument(
        string|object $value,
        array $arguments,
    ): void {
        $result = self::formatter()->format(
            new Formatting($value, $arguments),
        );

        self::assertSame(Reason::ArgumentsInvalid, $result->reason());
    }

    /**
     * the digits are checked apart in a locale of the data of ICU
     * and in one outside it
     */
    #[Test]
    public function givesArgumentsInvalidForWrongDecimalsOutsideTheData(): void
    {
        $formatter = self::formatter();
        $result = null;

        self::triggeredErrors(
            static function () use ($formatter, &$result): void {
                $result = $formatter->format(new Formatting(
                    self::money('1', 'USD'),
                    ['decimals' => '-1'],
                    new PageLocale(
                        Locale::fromIdentifier('arg'),
                        isLoadedByWordPress: true,
                    ),
                ));
            },
        );

        self::assertInstanceOf(Result::class, $result);
        self::assertSame(Reason::ArgumentsInvalid, $result->reason());
    }

    /**
     * @return iterable<string, array{string|object, array<string, string>}>
     */
    public static function wrongAmounts(): iterable
    {
        yield 'text that is no decimal' => ['one', ['currency' => 'EUR']];
        yield 'text that is no decimal, without a currency' => ['one', []];
        yield 'number' => [new Decimal('1'), []];
    }

    /**
     * @param array<string, string> $arguments
     */
    #[Test]
    #[DataProvider('wrongAmounts')]
    public function givesValueNotFormattedForAValueThatIsNoAmount(
        string|object $value,
        array $arguments,
    ): void {
        $result = self::formatter()->format(
            new Formatting($value, $arguments),
        );

        self::assertSame(Reason::ValueNotFormatted, $result->reason());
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
        yield 'loaded by WordPress and of the data of ICU' => [
            new PageLocale(
                Locale::fromIdentifier('de-DE'),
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
                    ->format(
                        new Formatting(
                            self::money('1234.5', 'EUR'),
                            [],
                            $pageLocale,
                        ),
                    );
            },
        );

        self::assertInstanceOf(Result::class, $result);
        self::assertSame($isLocalized, $result->isLocalized());
    }

    private static function formatter(): CurrencyFormatter
    {
        $icuLocales = new IcuLocales();
        $icuNumbers = new IcuNumbers(
            new IcuNumberingSystems(new WordPressFailureReports()),
        );
        $coreLocale = self::coreLocale();
        $wordPressNumbers
            = new WordPressNumbers($icuLocales, $icuNumbers, $coreLocale);
        $failureReports = new WordPressFailureReports();

        return new CurrencyFormatter(
            new DecimalFormatter(
                $icuLocales,
                $icuNumbers,
                $wordPressNumbers,
                $coreLocale,
                $failureReports,
            ),
            $icuLocales,
            $icuNumbers,
            $wordPressNumbers,
            $failureReports,
        );
    }

    private static function money(string $amount, string $currency): Money
    {
        return new Money(new Decimal($amount), $currency);
    }
}
