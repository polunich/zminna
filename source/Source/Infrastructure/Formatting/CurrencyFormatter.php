<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Infrastructure\Formatting;

use Polunich\Zminna\Source\Application\Formatter;
use Polunich\Zminna\Source\Application\Report\Failure;
use Polunich\Zminna\Source\Application\Report\FailureReports;
use Polunich\Zminna\Source\Domain\Description\Description;
use Polunich\Zminna\Source\Domain\Description\Parameter;
use Polunich\Zminna\Source\Domain\Formatting\Decimal;
use Polunich\Zminna\Source\Domain\Formatting\Formatting;
use Polunich\Zminna\Source\Domain\Formatting\Money;
use Polunich\Zminna\Source\Domain\Lookup\Reason;
use Polunich\Zminna\Source\Domain\Lookup\Result;

/**
 * the formatter `currency`: a `Money`,
 * or a decimal as text with the argument `currency`.
 * where the data of ICU hold the locale, they give the symbol,
 * its place, the sign and the count of digits of the currency,
 * and the amount is the number of the formatter `number`
 * in a locale that WordPress loaded, so that one page writes both alike,
 * and that of the data in any other;
 * elsewhere the text is the number of the formatter `number`
 * and the code of the currency, which this formatter reports,
 * since a host with the data shows another text.
 * the arguments `decimals` and `rounding_mode` round the amount
 * on its digits, never through a float
 *
 * @internal
 */
final class CurrencyFormatter implements Formatter
{
    public function __construct(
        private readonly DecimalFormatter $numbers,
        private readonly IcuLocales $icuLocales,
        private readonly IcuNumbers $icuNumbers,
        private readonly FailureReports $failureReports,
    ) {}

    public function name(): string
    {
        return 'currency';
    }

    public function types(): array
    {
        return [Money::class];
    }

    public function description(): Description
    {
        return new Description(__('currency', 'zminna'), [
            new Parameter(
                'currency',
                __('currency code for an amount given as text', 'zminna'),
            ),
            new Parameter(
                'decimals',
                __('digits after the decimal separator', 'zminna'),
            ),
            DecimalFormatter::roundingModeParameter(),
        ]);
    }

    public function format(Formatting $formatting): Result
    {
        $money = self::money($formatting);

        if ($money instanceof Reason) {
            return Result::withoutValue($money);
        }

        $locale = $formatting->locale();

        if ($this->icuLocales->holds($locale)) {
            return $this->icuResult($money, $formatting);
        }

        $this->failureReports->reportOnce(
            __METHOD__,
            Failure::MoneyFellBack,
            $locale->code(),
        );
        $amount = $money->amount();
        $rounded = DecimalFormatter::rounded(
            $amount,
            $formatting,
            $amount->scale(),
        );

        if ($rounded === null) {
            return Result::withoutValue(Reason::ArgumentsInvalid);
        }

        return Result::withValue(
            $this->plainText($rounded, $money, $formatting),
        );
    }

    /**
     * the amount that the formatting gives:
     * a `Money` without the argument `currency`, or a decimal as text with it;
     * otherwise the reason that there is none,
     * that of the value before that of the argument
     */
    private static function money(Formatting $formatting): Money|Reason
    {
        $value = $formatting->value();
        $currency = $formatting->argument('currency');

        if ($value instanceof Money) {
            return $currency === null ? $value : Reason::ArgumentsInvalid;
        }

        if (!is_string($value) || !Decimal::isDecimal($value)) {
            return Reason::ValueNotFormatted;
        }

        if ($currency === null || !Money::isCurrencyCode($currency)) {
            return Reason::ArgumentsInvalid;
        }

        return new Money(new Decimal($value), $currency);
    }

    /**
     * the money through ICU, with the digits of the currency by default
     */
    private function icuResult(Money $money, Formatting $formatting): Result
    {
        $locale = $formatting->locale();
        $currency = $money->currency();
        $rounded = DecimalFormatter::rounded(
            $money->amount(),
            $formatting,
            $this->icuNumbers->currencyDigits($locale, $currency),
        );

        if ($rounded === null) {
            return Result::withoutValue(Reason::ArgumentsInvalid);
        }

        if (!$locale->isLoadedByWordPress()) {
            return Result::withValue(
                $this->icuNumbers->moneyText($locale, $rounded, $currency),
            );
        }

        $magnitude = new Decimal(ltrim($rounded->text(), '-'));

        return Result::withValue($this->icuNumbers->moneyTextAround(
            $this->numbers->text($magnitude, $formatting),
            $locale,
            $rounded,
            $currency,
        ));
    }

    /**
     * the rounded amount as the formatter `number` gives it,
     * and the code of the currency after a no-break space
     */
    private function plainText(
        Decimal $rounded,
        Money $money,
        Formatting $formatting,
    ): string {
        return $this->numbers->text($rounded, $formatting)
            . "\u{00A0}"
            . $money->currency();
    }
}
