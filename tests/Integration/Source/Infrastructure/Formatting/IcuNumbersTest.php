<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Infrastructure\Formatting;

use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Source\Domain\Formatting\Decimal;
use Polunich\Zminna\Source\Infrastructure\Formatting\IcuNumberingSystems;
use Polunich\Zminna\Source\Infrastructure\Formatting\IcuNumbers;
use Polunich\Zminna\Source\Infrastructure\WordPressFailureReports;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

#[RequiresPhpExtension('intl')]
final class IcuNumbersTest extends WordPressTestCase
{
    /**
     * one page may show numbers in several locales of a language,
     * and each locale groups a number from its own count of digits
     */
    #[Test]
    public function groupsANumberByTheLocaleOfEachCall(): void
    {
        $numbers = self::numbers();
        $number = new Decimal('1234');
        $ofSpain = Locale::fromIdentifier('es-ES');
        $ofMexico = Locale::fromIdentifier('es-MX');

        $texts = [
            $numbers->numberText($ofSpain, $number),
            $numbers->numberText($ofMexico, $number),
            $numbers->numberText($ofSpain, $number),
        ];

        self::assertSame(['1234', '1,234', '1234'], $texts);
    }

    #[Test]
    public function writesAsciiDigitsInALocaleThatNamesOtherDigits(): void
    {
        $text = self::numbers()->latinNumberText(
            Locale::fromIdentifier('en-US-u-nu-arab'),
            new Decimal('1234.5'),
        );

        self::assertSame('1,234.5', $text);
    }

    /**
     * intl writes an unknown currency by its code,
     * so the text of one unit of `AB1` has the digit 1 twice,
     * and the place of the amount in it cannot be told
     */
    #[Test]
    public function namesTheCurrencyAndTheLocaleOfAnAmountItCannotWrite(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage(
            'intl formats no amount of the currency "AB1" in the locale'
            . ' "uk": "',
        );

        self::numbers()->moneyText(
            Locale::fromIdentifier('uk'),
            new Decimal('1.50'),
            'AB1',
        );
    }

    private static function numbers(): IcuNumbers
    {
        return new IcuNumbers(
            new IcuNumberingSystems(new WordPressFailureReports()),
        );
    }
}
