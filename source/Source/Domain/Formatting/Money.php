<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Domain\Formatting;

use Polunich\Zminna\Shared\Domain\MessageValue;

/**
 * an amount of money: a decimal and the code of its currency,
 * as ISO 4217 names it, such as `UAH`;
 * a typed value that the formatter `currency` turns into text
 *
 * @api
 */
final readonly class Money
{
    private const CURRENCY = '/\A[A-Z]{3}\z/';

    /**
     * @api
     *
     * @throws \InvalidArgumentException when the currency is not three
     *         capital letters
     */
    public function __construct(
        private Decimal $amount,
        private string $currency,
    ) {
        if (!self::isCurrencyCode($currency)) {
            throw new \InvalidArgumentException(sprintf(
                '%s is not the code of a currency, three capital letters such as "UAH".',
                json_encode($currency, MessageValue::FLAGS),
            ));
        }
    }

    /**
     * whether the text is the code of a currency: three capital letters
     */
    public static function isCurrencyCode(string $text): bool
    {
        return preg_match(self::CURRENCY, $text) === 1;
    }

    public function amount(): Decimal
    {
        return $this->amount;
    }

    /**
     * the code of the currency, such as `UAH`
     */
    public function currency(): string
    {
        return $this->currency;
    }
}
