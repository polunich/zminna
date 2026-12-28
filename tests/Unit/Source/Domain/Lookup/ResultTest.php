<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Source\Domain\Lookup;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Source\Domain\Formatting\Decimal;
use Polunich\Zminna\Source\Domain\Lookup\Reason;
use Polunich\Zminna\Source\Domain\Lookup\Result;

final class ResultTest extends TestCase
{
    #[Test]
    public function holdsAValueAndNoReason(): void
    {
        $result = Result::withValue('rabbit 1');

        self::assertSame('rabbit 1', $result->value());
        self::assertNull($result->reason());
    }

    #[Test]
    public function tellsALocalizedValueFromOneToTranslate(): void
    {
        $localized = Result::withLocalizedValue('1.234,5');

        self::assertSame('1.234,5', $localized->value());
        self::assertTrue($localized->isLocalized());
        self::assertFalse(Result::withValue('rabbit')->isLocalized());
    }

    #[Test]
    public function holdsAnEmptyValue(): void
    {
        self::assertSame('', Result::withValue('')->value());
    }

    #[Test]
    public function holdsAReasonAndNoValue(): void
    {
        $result = Result::withoutValue(Reason::ValueNotFound);

        self::assertNull($result->value());
        self::assertNull($result->typedValue());
        self::assertSame(Reason::ValueNotFound, $result->reason());
    }

    #[Test]
    public function holdsATypedValueAndNoTextOrReason(): void
    {
        $number = new Decimal('5');
        $result = Result::withTypedValue($number);

        self::assertSame($number, $result->typedValue());
        self::assertNull($result->value());
        self::assertNull($result->reason());
    }

    #[Test]
    public function holdsNoTypedValueBesideText(): void
    {
        self::assertNull(Result::withValue('5')->typedValue());
    }
}
