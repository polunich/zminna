<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Infrastructure\Formatting;

use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Shared\Domain\MessageValue;
use Polunich\Zminna\Source\Application\Report\Failure;
use Polunich\Zminna\Source\Application\Report\FailureReports;

/**
 * the numbering systems that ICU writes a locale in,
 * for a locale that `IcuLocales` holds:
 * the one that the keyword `nu` of the locale names,
 * or the default one that the data of ICU give the locale.
 *
 * a numeric system has ten digits, as every default one does,
 * and a number is composed of them with the separators of the locale.
 * an algorithmic system has rules and no digits, as Roman numerals:
 * ICU writes the whole numbers of a date by them,
 * while a number with a fraction would lose digits.
 *
 * a locale may name any well-formed system.
 * where the one that it names does not serve,
 * its default one takes the place, which is reported,
 * as `Intl.NumberFormat` of ECMA-402 leaves out a type of `nu`
 * that it does not support
 *
 * @internal
 */
final class IcuNumberingSystems
{
    /**
     * the key of the numbering system among the keywords of a locale
     */
    private const KEY = 'nu';

    /**
     * the numbering system of ASCII digits,
     * with the separators and the patterns that go with them
     */
    private const LATIN = 'latn';

    /**
     * the pattern of ICU for a number in one digit or more,
     * with no sign, group or separator
     */
    private const DIGIT_PATTERN = '0';

    /**
     * the digits of the numbering system of each locale by its identifier,
     * each by the ASCII digit that it stands for;
     * null where the system has none or ICU does not know it.
     * they are kept for speed alone:
     * reading them takes about as long as the rest of a number
     *
     * @var array<string, non-empty-array<non-empty-string>|null>
     */
    private array $digitsByLocale = [];

    public function __construct(
        private readonly FailureReports $failureReports,
    ) {}

    /**
     * the locale that a number of the locale is written in:
     * the locale itself where its numbering system has digits
     */
    public function numberLocale(Locale $locale): Locale
    {
        return $this->digits($locale) !== null
            ? $locale
            : $this->inDefaultSystem(__METHOD__, $locale);
    }

    /**
     * the locale that a date of the locale is written in:
     * the locale itself where ICU knows its numbering system,
     * with digits or without
     */
    public function dateLocale(Locale $locale): Locale
    {
        return self::formatter($locale) !== null
            ? $locale
            : $this->inDefaultSystem(__METHOD__, $locale);
    }

    /**
     * the locale in ASCII digits
     */
    public function latinLocale(Locale $locale): Locale
    {
        return $locale->withUnicodeKeyword(self::KEY, self::LATIN);
    }

    /**
     * the text with its numbers, which are written in ASCII digits,
     * in the numbering system of the locale:
     * each digit in the one that stands for it,
     * or each whole number by the rules of a system without digits,
     * which write no zero before a number
     *
     * @param Locale $locale one that `numberLocale()`
     *        or `dateLocale()` gave
     *
     * @return ($text is non-empty-string ? non-empty-string : string)
     *
     * @throws \RuntimeException when intl fails to write a number
     */
    public function numbersText(Locale $locale, string $text): string
    {
        $digits = $this->digits($locale);

        if ($digits !== null) {
            return strtr($text, $digits);
        }

        $formatter = self::formatter($locale);

        return (string) preg_replace_callback(
            '/[0-9]+/',
            static fn(array $match): string
                => self::numberText($locale, $formatter, (int) $match[0]),
            $text,
        );
    }

    /**
     * the locale without the numbering system that it names
     *
     * @param string $functionName the method that reports the change
     */
    private function inDefaultSystem(
        string $functionName,
        Locale $locale,
    ): Locale {
        $defaultLocale = $locale->withoutUnicodeKeyword(self::KEY);
        $this->failureReports->reportOnce(
            $functionName,
            Failure::NumberingSystemFellBack,
            $locale->identifier(),
            $defaultLocale->identifier(),
        );

        return $defaultLocale;
    }

    /**
     * @return non-empty-array<non-empty-string>|null
     */
    private function digits(Locale $locale): ?array
    {
        $identifier = $locale->identifier();

        if (!array_key_exists($identifier, $this->digitsByLocale)) {
            $this->digitsByLocale[$identifier] = self::readDigits($locale);
        }

        return $this->digitsByLocale[$identifier];
    }

    /**
     * the ten digits as ICU writes them.
     * they are read one by one: those of `hanidec`
     * do not follow each other in Unicode
     *
     * @return non-empty-array<non-empty-string>|null
     *
     * @throws \RuntimeException when intl fails to write a digit
     */
    private static function readDigits(Locale $locale): ?array
    {
        $formatter = self::formatter($locale);

        if ($formatter === null || !self::hasDigits($formatter)) {
            return null;
        }

        $formatter->setPattern(self::DIGIT_PATTERN);
        $digits = [];

        foreach (range(0, 9) as $digit) {
            $digits[$digit] = self::numberText($locale, $formatter, $digit);
        }

        return $digits;
    }

    /**
     * a formatter of numbers in the locale,
     * or null where ICU does not know its numbering system:
     * intl then throws, whichever way a site has it give its errors
     */
    private static function formatter(Locale $locale): ?\NumberFormatter
    {
        try {
            return new \NumberFormatter(
                $locale->identifier(),
                \NumberFormatter::DECIMAL,
            );
        } catch (\IntlException) {
            return null;
        }
    }

    /**
     * whether the formatter writes in digits:
     * one that writes by rules has no symbol for zero,
     * for which intl gives `false`,
     * or throws on a site that has it throw its errors
     */
    private static function hasDigits(\NumberFormatter $formatter): bool
    {
        try {
            $zero = $formatter->getSymbol(\NumberFormatter::ZERO_DIGIT_SYMBOL);
        } catch (\IntlException) {
            return false;
        }

        return is_string($zero);
    }

    /**
     * @return non-empty-string
     *
     * @throws \RuntimeException when intl fails to write the number
     */
    private static function numberText(
        Locale $locale,
        ?\NumberFormatter $formatter,
        int $number,
    ): string {
        $text = $formatter?->format($number);

        if (!is_string($text) || $text === '') {
            throw new \RuntimeException(sprintf(
                'intl does not write the number %s in the locale %s: %s.',
                json_encode($number, MessageValue::FLAGS),
                json_encode($locale->identifier(), MessageValue::FLAGS),
                json_encode(intl_get_error_message(), MessageValue::FLAGS),
            ));
        }

        return $text;
    }
}
