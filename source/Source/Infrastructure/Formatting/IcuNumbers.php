<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Infrastructure\Formatting;

use Locale as IntlLocale;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Shared\Domain\MessageValue;
use Polunich\Zminna\Source\Domain\Formatting\Decimal;

/**
 * writes numbers and money by the data of ICU,
 * for a locale that `IcuLocales` holds
 *
 * @internal
 */
final class IcuNumbers
{
    /**
     * the key of the currency among the keywords of a locale
     */
    private const CURRENCY_KEY = 'cu';

    /**
     * the `minimumGroupingDigits` of each locale by its identifier.
     * they are kept for speed alone:
     * without them a number takes about half as long again
     *
     * @var array<string, int>
     */
    private array $minimumGroupingDigitsByLocale = [];

    public function __construct(
        private readonly IcuNumberingSystems $numberingSystems,
    ) {}

    /**
     * the number in the locale: the digits, the separators, the grouping
     * and the minus sign of the locale,
     * and as many digits after the separator as the number has.
     * the text is composed from the symbols of the locale,
     * so that no float rounds the number and no integer bounds it
     *
     * @throws \RuntimeException when intl fails to give a symbol
     */
    public function numberText(Locale $locale, Decimal $number): string
    {
        $numberLocale = $this->numberingSystems->numberLocale($locale);
        $formatter = new \NumberFormatter(
            $numberLocale->identifier(),
            \NumberFormatter::DECIMAL,
        );
        $body = $this->magnitudeText(
            $numberLocale,
            $formatter,
            $number,
            \NumberFormatter::DECIMAL_SEPARATOR_SYMBOL,
            \NumberFormatter::GROUPING_SEPARATOR_SYMBOL,
        );

        return str_starts_with($number->text(), '-')
            ? self::negative($formatter, $body)
            : self::positive($formatter, $body);
    }

    /**
     * the number in the locale, as `numberText()` gives it, in ASCII digits
     *
     * @throws \RuntimeException when intl fails to give a symbol
     */
    public function latinNumberText(Locale $locale, Decimal $number): string
    {
        return $this->numberText(
            $this->numberingSystems->latinLocale($locale),
            $number,
        );
    }

    /**
     * the digits after the separator that the currency takes in the locale
     *
     * @throws \RuntimeException when intl fails to give them
     */
    public function currencyDigits(Locale $locale, string $currency): int
    {
        $numberLocale = $this->numberingSystems->numberLocale($locale);
        $formatter = self::currencyFormatter($numberLocale, $currency);
        $digits = $formatter->getAttribute(\NumberFormatter::FRACTION_DIGITS);

        // intl declares a float and `false` for its other attributes;
        // the digits of a currency are an integer
        if (!is_int($digits)) {
            throw new \RuntimeException(sprintf(
                'intl gives no digits of the currency %s in the locale %s: %s.',
                json_encode($currency, MessageValue::FLAGS),
                json_encode($numberLocale->identifier(), MessageValue::FLAGS),
                json_encode($formatter->getErrorMessage(), MessageValue::FLAGS),
            ));
        }

        return $digits;
    }

    /**
     * the amount in the currency in the locale, with its symbol,
     * in the digits, the separators and the grouping
     * that the locale gives money
     *
     * @throws \RuntimeException when intl fails to write the currency
     */
    public function moneyText(
        Locale $locale,
        Decimal $amount,
        string $currency,
    ): string {
        $numberLocale = $this->numberingSystems->numberLocale($locale);
        $formatter = self::currencyFormatter($numberLocale, $currency);

        return $this->aroundUnit(
            $formatter,
            $numberLocale,
            $amount,
            $currency,
            $this->magnitudeText(
                $numberLocale,
                $formatter,
                $amount,
                \NumberFormatter::MONETARY_SEPARATOR_SYMBOL,
                \NumberFormatter::MONETARY_GROUPING_SEPARATOR_SYMBOL,
            ),
        );
    }

    /**
     * the amount in the currency in the locale, with its symbol,
     * around a text of its magnitude in ASCII digits, which stays as it is
     *
     * @throws \RuntimeException when intl fails to write the currency
     */
    public function moneyTextAround(
        string $magnitudeText,
        Locale $locale,
        Decimal $amount,
        string $currency,
    ): string {
        $latinLocale = $this->numberingSystems->latinLocale($locale);

        return $this->aroundUnit(
            self::currencyFormatter($latinLocale, $currency),
            $latinLocale,
            $amount,
            $currency,
            $magnitudeText,
        );
    }

    /**
     * the magnitude of the number in the digits of the locale,
     * with the two separators under their symbols
     *
     * @throws \RuntimeException when intl fails to give a symbol
     */
    private function magnitudeText(
        Locale $locale,
        \NumberFormatter $formatter,
        Decimal $number,
        int $decimalSeparator,
        int $groupingSeparator,
    ): string {
        $parts = explode('.', ltrim($number->text(), '-'));
        $text = implode(
            self::given($formatter->getSymbol($groupingSeparator), $formatter),
            $this->groups($locale, $formatter, $parts[0]),
        );

        if (isset($parts[1])) {
            $separator = $formatter->getSymbol($decimalSeparator);
            $text .= self::given($separator, $formatter) . $parts[1];
        }

        return $this->numberingSystems->numbersText($locale, $text);
    }

    /**
     * the text of one unit of the currency, with the sign of the amount,
     * and the text of the magnitude in place of its one digit:
     * the pattern of the locale puts the symbol, the sign
     * and the space between them, and no float holds the amount.
     * the attributes of the prefix and of the suffix lack that space
     *
     * @throws \RuntimeException when intl fails to write the currency
     */
    private function aroundUnit(
        \NumberFormatter $formatter,
        Locale $locale,
        Decimal $amount,
        string $currency,
        string $magnitudeText,
    ): string {
        $formatter->setAttribute(\NumberFormatter::FRACTION_DIGITS, 0);
        $isNegative = str_starts_with($amount->text(), '-');
        $unit = $formatter->formatCurrency($isNegative ? -1.0 : 1.0, $currency);
        $one = $this->numberingSystems->numbersText($locale, '1');
        $around = is_string($unit) ? explode($one, $unit) : [];

        if (count($around) !== 2) {
            throw new \RuntimeException(sprintf(
                'intl formats no amount of the currency %s in the locale %s: %s.',
                json_encode($currency, MessageValue::FLAGS),
                json_encode($locale->identifier(), MessageValue::FLAGS),
                json_encode($formatter->getErrorMessage(), MessageValue::FLAGS),
            ));
        }

        return $around[0] . $magnitudeText . $around[1];
    }

    /**
     * the groups of the digits of an integer part, by the sizes
     * of the groups of the locale, or the integer part whole
     * where the locale writes no separator in it (`groupingSize()`)
     *
     * @return non-empty-list<string>
     */
    private function groups(
        Locale $locale,
        \NumberFormatter $formatter,
        string $integer,
    ): array {
        $size = $this->groupingSize($locale, $formatter, strlen($integer));
        $secondarySize = $formatter->getAttribute(
            \NumberFormatter::SECONDARY_GROUPING_SIZE,
        );
        $groups = [];
        $rest = $integer;
        $groupSize = $size ?? strlen($integer);

        while (strlen($rest) > $groupSize) {
            array_unshift($groups, substr($rest, -$groupSize));
            $rest = substr($rest, 0, -$groupSize);

            if (is_int($secondarySize) && $secondarySize > 0) {
                $groupSize = $secondarySize;
            }
        }

        return [$rest, ...$groups];
    }

    /**
     * the size of the last group of an integer part of that many digits,
     * or null where the locale writes no separator in it:
     * a locale without groups,
     * and an integer part with fewer digits before that group
     * than the `minimumGroupingDigits` of the locale data of Unicode,
     * as Polish, with 2, writes `1000` and `10 000`.
     * `NumberFormatter` leaves that rule of the locale out,
     * and intl gives no access to the attribute that sets it
     */
    private function groupingSize(
        Locale $locale,
        \NumberFormatter $formatter,
        int $digitCount,
    ): ?int {
        $size = $formatter->getAttribute(\NumberFormatter::GROUPING_SIZE);

        if (!is_int($size) || $size <= 0) {
            return null;
        }

        $identifier = $locale->identifier();
        $minimum = $this->minimumGroupingDigitsByLocale[$identifier]
            ??= self::minimumGroupingDigits($formatter);

        return $digitCount >= $size + $minimum ? $size : null;
    }

    /**
     * the `minimumGroupingDigits` that the data of ICU hold
     * for the locale of the formatter:
     * those of the bundle of the locale that ICU resolves the asked one to,
     * or of the nearest of its parents that declares them,
     * and 1 where none does
     */
    private static function minimumGroupingDigits(
        \NumberFormatter $formatter,
    ): int {
        $name = $formatter->getLocale(IntlLocale::VALID_LOCALE);

        while (is_string($name) && $name !== '') {
            $bundle = IcuLocales::bundle($name);

            if ($bundle === null) {
                break;
            }

            $numbers = self::entry($bundle, 'NumberElements');
            $digits = $numbers instanceof \ResourceBundle
                ? self::entry($numbers, 'minimumGroupingDigits')
                : null;

            if (
                is_string($digits)
                && preg_match('/^[0-9]+$/D', $digits) === 1
            ) {
                return (int) $digits;
            }

            $name = self::parentLocale($name, $bundle);
        }

        return 1;
    }

    /**
     * the locale that the locale of the bundle inherits its data from,
     * or null for the root: the one that the bundle names,
     * where it is no shorter form of the locale, as `es_419` for `es_MX`;
     * otherwise the locale without its last part, and the root after that
     */
    private static function parentLocale(
        string $name,
        \ResourceBundle $bundle,
    ): ?string {
        if ($name === 'root') {
            return null;
        }

        $parent = self::entry($bundle, '%%Parent');

        if (is_string($parent)) {
            return $parent;
        }

        $end = strrpos($name, '_');

        return $end === false ? 'root' : substr($name, 0, $end);
    }

    /**
     * the entry that the bundle holds itself under the key, or null.
     * its entries are walked, since `get()` gives the entry of a parent
     * for a top key that the bundle lacks,
     * and an error of intl for a nested one
     */
    private static function entry(\ResourceBundle $bundle, string $key): mixed
    {
        foreach ($bundle as $name => $entry) {
            if ($name === $key) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * the body of a number that is not negative,
     * between the prefix and the suffix of the locale
     *
     * @throws \RuntimeException when intl fails to give one of the two
     */
    private static function positive(
        \NumberFormatter $formatter,
        string $body,
    ): string {
        $prefix = \NumberFormatter::POSITIVE_PREFIX;
        $suffix = \NumberFormatter::POSITIVE_SUFFIX;

        return self::given($formatter->getTextAttribute($prefix), $formatter)
            . $body
            . self::given($formatter->getTextAttribute($suffix), $formatter);
    }

    /**
     * the body of a negative number, between the prefix and the suffix
     * that the locale gives a negative number, its minus sign among them
     *
     * @throws \RuntimeException when intl fails to give one of the two
     */
    private static function negative(
        \NumberFormatter $formatter,
        string $body,
    ): string {
        $prefix = \NumberFormatter::NEGATIVE_PREFIX;
        $suffix = \NumberFormatter::NEGATIVE_SUFFIX;

        return self::given($formatter->getTextAttribute($prefix), $formatter)
            . $body
            . self::given($formatter->getTextAttribute($suffix), $formatter);
    }

    /**
     * the separator, the prefix or the suffix that intl gave.
     * a formatter that writes by rules has none, for which intl gives `false`;
     * no locale of `IcuNumberingSystems::numberLocale()` has such a formatter
     *
     * @throws \RuntimeException when intl gave none
     */
    private static function given(
        string|false $part,
        \NumberFormatter $formatter,
    ): string {
        if ($part === false) {
            throw new \RuntimeException(sprintf(
                'intl gives no separator, prefix or suffix of a number in the locale %s: %s.',
                json_encode(
                    $formatter->getLocale(IntlLocale::VALID_LOCALE),
                    MessageValue::FLAGS,
                ),
                json_encode($formatter->getErrorMessage(), MessageValue::FLAGS),
            ));
        }

        return $part;
    }

    /**
     * a formatter of money in the locale with the keyword of the currency
     */
    private static function currencyFormatter(
        Locale $locale,
        string $currency,
    ): \NumberFormatter {
        $currencyLocale = $locale
            ->withUnicodeKeyword(self::CURRENCY_KEY, $currency);

        return new \NumberFormatter(
            $currencyLocale->identifier(),
            \NumberFormatter::CURRENCY,
        );
    }
}
