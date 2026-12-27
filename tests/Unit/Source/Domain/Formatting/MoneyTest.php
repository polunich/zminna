<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Source\Domain\Formatting;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Shared\Domain\MessageValue;
use Polunich\Zminna\Source\Domain\Formatting\Decimal;
use Polunich\Zminna\Source\Domain\Formatting\Money;

final class MoneyTest extends TestCase
{
    #[Test]
    public function holdsAnAmountAndTheCodeOfItsCurrency(): void
    {
        $amount = new Decimal('1234.50');
        $money = new Money($amount, 'UAH');

        self::assertTrue(Money::isCurrencyCode('UAH'));
        self::assertSame($amount, $money->amount());
        self::assertSame('UAH', $money->currency());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function nonCurrencies(): iterable
    {
        yield 'lowercase' => ['uah'];
        yield 'two letters' => ['UA'];
        yield 'four letters' => ['UAHH'];
        yield 'empty' => [''];
        yield 'space' => [' UAH'];
        yield 'line feed at the end' => ["UAH\n"];
        yield 'markup' => ['<b>'];
    }

    #[Test]
    #[DataProvider('nonCurrencies')]
    public function refusesACodeThatIsNoCurrency(string $code): void
    {
        self::assertFalse(Money::isCurrencyCode($code));
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            json_encode($code, MessageValue::FLAGS)
                . ' is not the code of a currency, three capital letters such'
                . ' as "UAH".',
        );

        new Money(new Decimal('1'), $code);
    }
}
