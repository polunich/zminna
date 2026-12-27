<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Infrastructure\Formatting;

use Polunich\Zminna\Locale\Application\CoreLocale;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Source\Domain\Formatting\Decimal;

/**
 * writes numbers as the page shows them
 * in the locale whose translation WordPress gives:
 * with the separators of the translation, in groups of three digits.
 * a translation may leave a separator out,
 * and WordPress then puts in the default of `number_format()`,
 * the comma or the dot of English, beside a separator of the locale:
 * such a number is written by the data of ICU where they hold the locale
 *
 * @internal
 */
final readonly class WordPressNumbers
{
    /**
     * the separators that WordPress puts in
     * where the translation has none (`WP_Locale::init()`)
     */
    private const DEFAULT_DECIMAL_POINT = '.';

    private const DEFAULT_THOUSANDS_SEPARATOR = ',';

    /**
     * the digits of a group, as `number_format()` groups them
     */
    private const GROUP_SIZE = 3;

    public function __construct(
        private IcuLocales $icuLocales,
        private IcuNumbers $icuNumbers,
        private CoreLocale $coreLocale,
    ) {}

    /**
     * the number with as many digits after the separator as it has,
     * in ASCII digits, as WordPress writes them,
     * through the filter `number_format_i18n` of WordPress.
     * WordPress keeps the separators as HTML, a space as `&nbsp;`,
     * while a value is text,
     * so the entities become the characters that they stand for
     */
    public function numberText(Decimal $number): string
    {
        $text = $this->unfilteredText($number);

        /** This filter is documented in wp-includes/functions.php */
        $filtered = apply_filters(
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
            'number_format_i18n',
            $text,
            (float) $number->text(),
            $number->scale(),
        );

        return self::decoded(is_string($filtered) ? $filtered : $text);
    }

    private function unfilteredText(Decimal $number): string
    {
        [$decimalPoint, $thousandsSeparator] = self::separators();
        $locale = new Locale(
            $this->coreLocale->translationLocaleCode()->text(),
            isLoadedByWordPress: true,
        );

        if (
            !self::areOfTheLocale($decimalPoint, $thousandsSeparator)
            && $this->icuLocales->holds($locale)
        ) {
            return $this->icuNumbers->latinNumberText($locale, $number);
        }

        $decimal = $number->text();
        $isNegative = str_starts_with($decimal, '-');
        $parts = explode('.', ltrim($decimal, '-'));
        $groups = array_map(
            strrev(...),
            str_split(strrev($parts[0]), self::GROUP_SIZE),
        );
        $integer = implode($thousandsSeparator, array_reverse($groups));
        $fraction = isset($parts[1]) ? $decimalPoint . $parts[1] : '';

        return ($isNegative ? '-' : '') . $integer . $fraction;
    }

    /**
     * the decimal point and the separator of thousands
     * that WordPress writes numbers with
     *
     * @return array{string, string}
     */
    private static function separators(): array
    {
        global $wp_locale;

        $separators = $wp_locale instanceof \WP_Locale
            ? $wp_locale->number_format
            : [];
        $decimalPoint = $separators['decimal_point']
            ?? self::DEFAULT_DECIMAL_POINT;
        $thousandsSeparator = $separators['thousands_sep']
            ?? self::DEFAULT_THOUSANDS_SEPARATOR;

        return [
            is_string($decimalPoint) ? $decimalPoint : '',
            is_string($thousandsSeparator) ? $thousandsSeparator : '',
        ];
    }

    /**
     * whether the separators are those of the locale:
     * the translation has both, or code of the site set another one.
     * two alike do not tell the thousands from the fraction,
     * and a letter or a digit comes from a translated key, not from a separator
     */
    private static function areOfTheLocale(
        string $decimalPoint,
        string $thousandsSeparator,
    ): bool {
        $decimalPointText = self::decoded($decimalPoint);
        $thousandsSeparatorText = self::decoded($thousandsSeparator);

        if (
            $decimalPointText === $thousandsSeparatorText
            || preg_match(
                '/[\p{L}\p{N}]/u',
                $decimalPointText . $thousandsSeparatorText,
            ) === 1
        ) {
            return false;
        }

        // texts of WordPress, found in its default text domain
        // phpcs:disable WordPress.WP.I18n
        $translatedDecimalPoint = __('number_format_decimal_point');
        $translatedThousandsSeparator = __('number_format_thousands_sep');
        // phpcs:enable WordPress.WP.I18n

        $hasDecimalPoint
            = $translatedDecimalPoint !== 'number_format_decimal_point';
        $hasThousandsSeparator
            = $translatedThousandsSeparator !== 'number_format_thousands_sep';

        if ($hasDecimalPoint && $hasThousandsSeparator) {
            return true;
        }

        $givenDecimalPoint = $hasDecimalPoint
            ? $translatedDecimalPoint
            : self::DEFAULT_DECIMAL_POINT;
        $givenThousandsSeparator = $hasThousandsSeparator
            ? str_replace(' ', '&nbsp;', $translatedThousandsSeparator)
            : self::DEFAULT_THOUSANDS_SEPARATOR;

        return $decimalPoint !== $givenDecimalPoint
            || $thousandsSeparator !== $givenThousandsSeparator;
    }

    private static function decoded(string $html): string
    {
        return html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
