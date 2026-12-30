<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Source\Domain\Lookup;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Domain\PageLocale;
use Polunich\Zminna\Source\Domain\Lookup\ArgumentSet;
use Polunich\Zminna\Source\Domain\Lookup\Context;
use Polunich\Zminna\Source\Domain\Lookup\Lookup;

final class LookupTest extends TestCase
{
    #[Test]
    public function givesItsArgumentSetsAndWhatItsContextHolds(): void
    {
        $argumentSets = [
            new ArgumentSet(['id' => '616', 'field' => 'quantity']),
            new ArgumentSet(['id' => '617', 'field' => 'quantity']),
        ];
        $requestData = [
            'status' => 'available',
            'quantity' => 2,
            'complete' => true,
        ];

        $pageLocale = new PageLocale(
            Locale::fromIdentifier('uk'),
            isLoadedByWordPress: true,
        );

        $lookup = new Lookup(
            $argumentSets,
            new Context($pageLocale, $requestData),
        );

        self::assertSame($argumentSets, $lookup->argumentSets());
        self::assertSame($requestData, $lookup->requestData());
        self::assertSame($pageLocale, $lookup->pageLocale());
    }

    #[Test]
    public function hasTheBuiltInLocaleAndNoRequestDataUnlessGiven(): void
    {
        $lookup = new Lookup([new ArgumentSet(['id' => '1'])]);

        self::assertSame([], $lookup->requestData());
        self::assertEquals(
            new PageLocale(
                Locale::fromIdentifier('en-US'),
                isLoadedByWordPress: false,
            ),
            $lookup->pageLocale(),
        );
    }

    #[Test]
    public function listsArgumentSetsGivenUnderAnyKeys(): void
    {
        $argumentSet = new ArgumentSet(['id' => '1']);

        // @phpstan-ignore argument.type (an array with a gap)
        $lookup = new Lookup([1 => $argumentSet]);

        self::assertSame([$argumentSet], $lookup->argumentSets());
    }

    /**
     * @return iterable<string, array{array<mixed>, string}>
     */
    public static function wrongArgumentSets(): iterable
    {
        yield 'text in place of an argument set' => [
            ['id=1'],
            'a value of type "string" is not an argument set.',
        ];
        yield 'an array among the argument sets' => [
            [new ArgumentSet([]), ['id' => '1']],
            'a value of type "array" is not an argument set.',
        ];
    }

    /**
     * @param array<mixed> $argumentSets
     */
    #[Test]
    #[DataProvider('wrongArgumentSets')]
    public function refusesArgumentSetsOfTheWrongType(
        array $argumentSets,
        string $message,
    ): void {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        // @phpstan-ignore argument.type (argument sets of the wrong type)
        new Lookup($argumentSets);
    }
}
