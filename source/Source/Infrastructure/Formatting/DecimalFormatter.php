<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Infrastructure\Formatting;

use Polunich\Zminna\Locale\Application\CoreLocale;
use Polunich\Zminna\Locale\Domain\PageLocale;
use Polunich\Zminna\Source\Application\Formatter;
use Polunich\Zminna\Source\Application\Report\Failure;
use Polunich\Zminna\Source\Application\Report\FailureReports;
use Polunich\Zminna\Source\Domain\Description\Choice;
use Polunich\Zminna\Source\Domain\Description\Description;
use Polunich\Zminna\Source\Domain\Description\Parameter;
use Polunich\Zminna\Source\Domain\Formatting\Decimal;
use Polunich\Zminna\Source\Domain\Formatting\Formatting;
use Polunich\Zminna\Source\Domain\Formatting\RoundingMode;
use Polunich\Zminna\Source\Domain\Lookup\Reason;
use Polunich\Zminna\Source\Domain\Lookup\Result;

/**
 * the formatter `number`: a `Decimal`, or a decimal as text,
 * rounded on its digits and never through a float.
 * the argument `decimals` sets the digits after the separator,
 * those of the number by default,
 * and `rounding_mode` sets how a half rounds,
 * away from zero by default, as `round()` rounds it.
 *
 * where WordPress loaded the locale for the request,
 * the number is written as the other numbers of the page
 * (`WordPressNumbers`);
 * otherwise with the digits, the separators and the grouping of the locale
 * in the data of ICU;
 * without them, as the numbers of the page all the same,
 * which this formatter reports
 *
 * @internal
 */
final class DecimalFormatter implements Formatter
{
    /**
     * the most digits after the separator that a tag may ask for,
     * so that no tag fills the memory of PHP with a text:
     * the most that `toFixed()` of ECMA-262 takes as well
     */
    private const MAX_DECIMALS = 100;

    public function __construct(
        private readonly IcuLocales $icuLocales,
        private readonly IcuNumbers $icuNumbers,
        private readonly WordPressNumbers $wordPressNumbers,
        private readonly CoreLocale $coreLocale,
        private readonly FailureReports $failureReports,
    ) {}

    public function name(): string
    {
        return 'number';
    }

    public function types(): array
    {
        return [Decimal::class];
    }

    public function description(): Description
    {
        return new Description(__('number', 'zminna'), [
            new Parameter(
                'decimals',
                __('digits after the decimal separator', 'zminna'),
            ),
            self::roundingModeParameter(),
        ]);
    }

    public function format(Formatting $formatting): Result
    {
        $number = self::number($formatting->value());

        if ($number === null) {
            return Result::withoutValue(Reason::ValueNotFormatted);
        }

        $rounded = self::rounded($number, $formatting, $number->scale());

        return $rounded === null
            ? Result::withoutValue(Reason::ArgumentsInvalid)
            : $this->resultIn($formatting->pageLocale(), $rounded);
    }

    /**
     * the number rounded on its digits
     * by the arguments `decimals` and `rounding_mode`:
     * to the default count of decimals where `decimals` is not given,
     * or null where it is no integer from 0 to `MAX_DECIMALS`
     */
    public static function rounded(
        Decimal $number,
        Formatting $formatting,
        int $defaultDecimals,
    ): ?Decimal {
        $decimals = self::decimals($formatting, $defaultDecimals);

        if ($decimals === null) {
            return null;
        }

        return $number->rounded($decimals, self::roundingMode($formatting));
    }

    /**
     * the number in the locale,
     * with as many digits after the separator as it has
     */
    public function resultIn(PageLocale $pageLocale, Decimal $number): Result
    {
        if ($pageLocale->isLoadedByWordPress()) {
            return Result::withLocalizedValue(
                $this->wordPressNumbers->numberText($number),
            );
        }

        $locale = $pageLocale->locale();

        if ($this->icuLocales->holds($locale)) {
            return Result::withLocalizedValue(
                $this->icuNumbers->numberText($locale, $number),
            );
        }

        $this->failureReports->reportOnce(
            __METHOD__,
            Failure::NumbersAndDatesFellBack,
            $locale->identifier(),
            $this->coreLocale->translationLocale()->identifier(),
        );

        return Result::withValue($this->wordPressNumbers->numberText($number));
    }

    /**
     * the number that the value is: a `Decimal`, or a decimal as text;
     * null for any other value
     */
    private static function number(string|object $value): ?Decimal
    {
        if ($value instanceof Decimal) {
            return $value;
        }

        return is_string($value) && Decimal::isDecimal($value)
            ? new Decimal($value)
            : null;
    }

    public static function roundingModeParameter(): Parameter
    {
        return new Parameter(
            'rounding_mode',
            __('rounding of a half', 'zminna'),
            [
                new Choice(
                    RoundingMode::HalfAwayFromZero->value,
                    __('away from zero', 'zminna'),
                ),
                new Choice(
                    RoundingMode::HalfTowardsZero->value,
                    __('toward zero', 'zminna'),
                ),
                new Choice(
                    RoundingMode::HalfEven->value,
                    __('to an even digit', 'zminna'),
                ),
                new Choice(
                    RoundingMode::HalfOdd->value,
                    __('to an odd digit', 'zminna'),
                ),
            ],
        );
    }

    /**
     * the digits after the separator that the argument `decimals` asks for,
     * the default without it, or null for a value outside its range
     */
    private static function decimals(
        Formatting $formatting,
        int $default,
    ): ?int {
        $decimals = $formatting->argument('decimals');

        if ($decimals === null) {
            return $default;
        }

        $count = (int) $decimals;

        if ((string) $count !== $decimals) {
            return null;
        }

        return $count >= 0 && $count <= self::MAX_DECIMALS ? $count : null;
    }

    /**
     * the mode that the argument `rounding_mode` gives;
     * the description of the formatter refuses a value of no mode
     */
    private static function roundingMode(Formatting $formatting): RoundingMode
    {
        $mode = $formatting->argument('rounding_mode') ?? '';

        return RoundingMode::tryFrom($mode) ?? RoundingMode::HalfAwayFromZero;
    }
}
