<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Infrastructure\Formatting;

use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Source\Domain\Formatting\Decimal;
use Polunich\Zminna\Source\Infrastructure\Formatting\IcuNumbers;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

/**
 * runs where intl is loaded, as the image of the tests holds it
 */
final class IcuNumbersTest extends WordPressTestCase
{
    /**
     * one page may show numbers in several locales,
     * each with the fewest digits that it groups
     */
    #[Test]
    public function groupsANumberByTheLocaleOfEachCall(): void
    {
        $numbers = new IcuNumbers();
        $number = new Decimal('1234');

        $spanish = new Locale('es', isLoadedByWordPress: false);
        $german = new Locale('de', isLoadedByWordPress: false);

        $texts = [
            $numbers->numberText($spanish, $number),
            $numbers->numberText($german, $number),
            $numbers->numberText($spanish, $number),
        ];

        self::assertSame(['1234', '1.234', '1234'], $texts);
    }

    /**
     * the extension intl takes text in UTF-8 alone
     */
    #[Test]
    public function namesTheCurrencyAndTheLocaleOfAnAmountThatIntlRefuses(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage(
            "intl formats no amount of the currency \"U\u{FFFD}\" in the locale"
            . ' "uk": "',
        );

        (new IcuNumbers())->moneyText(
            new Locale('uk', isLoadedByWordPress: false),
            new Decimal('1.50'),
            "U\xC3",
        );
    }
}
