<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Source\Domain\Formatting;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Domain\PageLocale;
use Polunich\Zminna\Source\Domain\Formatting\Decimal;
use Polunich\Zminna\Source\Domain\Formatting\Formatting;

final class FormattingTest extends TestCase
{
    #[Test]
    public function holdsTheValueTheArgumentsSortedAndThePageLocale(): void
    {
        $number = new Decimal('5');
        $pageLocale = new PageLocale(
            Locale::fromIdentifier('uk'),
            isLoadedByWordPress: true,
        );
        $formatting = new Formatting(
            $number,
            ['rounding_mode' => 'half_even', 'decimals' => '2'],
            $pageLocale,
        );

        self::assertSame($number, $formatting->value());
        self::assertSame(
            ['decimals' => '2', 'rounding_mode' => 'half_even'],
            $formatting->arguments(),
        );
        self::assertSame('2', $formatting->argument('decimals'));
        self::assertNull($formatting->argument('currency'));
        self::assertSame($pageLocale, $formatting->pageLocale());
    }

    #[Test]
    public function holdsTextWithoutArgumentsInEnglishOutsideWordPressByDefault(
    ): void {
        $formatting = new Formatting('5');

        self::assertSame('5', $formatting->value());
        self::assertSame([], $formatting->arguments());
        self::assertEquals(
            new PageLocale(
                Locale::fromIdentifier('en-US'),
                isLoadedByWordPress: false,
            ),
            $formatting->pageLocale(),
        );
    }

    /**
     * @return iterable<string, array{array<mixed>, string}>
     */
    public static function wrongFormattings(): iterable
    {
        yield 'integer name' => [
            ['2'],
            '0 cannot name an argument of a source or of a formatter',
        ];
        yield 'capital in a name' => [
            ['Decimals' => '2'],
            '"Decimals" cannot name an argument of a source or of a formatter',
        ];
        yield 'integer value' => [
            ['decimals' => 2],
            'the argument "decimals" has a value of type "int", not a string.',
        ];
        yield 'space at the end of a value' => [
            ['pattern' => 'j F '],
            '"j F " cannot be the value of an argument of a tag',
        ];
    }

    /**
     * @param array<mixed> $arguments
     */
    #[Test]
    #[DataProvider('wrongFormattings')]
    public function refusesAnArgumentOutsideTheGrammar(
        array $arguments,
        string $message,
    ): void {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        // @phpstan-ignore argument.type (the test breaks the contract)
        new Formatting('5', $arguments);
    }
}
