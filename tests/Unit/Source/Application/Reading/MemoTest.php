<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Source\Application\Reading;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Domain\PageLocale;
use Polunich\Zminna\Source\Application\Reading\Memo;
use Polunich\Zminna\Source\Domain\Lookup\Context;
use Polunich\Zminna\Source\Domain\Lookup\Reason;
use Polunich\Zminna\Source\Domain\Lookup\Result;

final class MemoTest extends TestCase
{
    #[Test]
    public function givesTheResultItRemembers(): void
    {
        $memo = new Memo();
        $result = Result::withValue('rabbit 1');
        $arguments = ['field' => 'name', 'id' => '10'];

        self::remember(
            $memo,
            'petstore/pet',
            1,
            self::context(['status' => 'available']),
            $arguments,
            $result,
        );

        self::assertSame(
            $result,
            self::remembered(
                $memo,
                'petstore/pet',
                1,
                self::context(['status' => 'available']),
                $arguments,
            ),
        );
    }

    #[Test]
    public function tellsSourcesSitesRequestDataAndArgumentsApart(): void
    {
        $memo = new Memo();
        $a = ['id' => '1'];
        $context = self::context(['k' => '1']);
        self::remember(
            $memo,
            'acme/a',
            1,
            $context,
            $a,
            Result::withValue('x'),
        );

        self::assertNull(self::remembered($memo, 'acme/b', 1, $context, $a));
        self::assertNull(self::remembered($memo, 'acme/a', 2, $context, $a));
        self::assertNull(
            self::remembered(
                $memo,
                'acme/a',
                1,
                self::context(['k' => '2']),
                $a,
            ),
        );
        self::assertNull(
            self::remembered(
                $memo,
                'acme/a',
                1,
                self::context(['j' => '1']),
                $a,
            ),
        );
        self::assertNull(
            self::remembered($memo, 'acme/a', 1, self::context([]), $a),
        );
        self::assertNull(
            self::remembered($memo, 'acme/a', 1, $context, ['id' => '01']),
        );
        self::assertNull(
            self::remembered($memo, 'acme/a', 1, $context, ['key' => '1']),
        );
        self::assertNull(
            self::remembered(
                $memo,
                'acme/a',
                1,
                $context,
                ['id' => '1', 'b' => 'c'],
            ),
        );
        self::assertNull(self::remembered($memo, 'acme/a', 1, $context, []));
    }

    /**
     * @return iterable<string, array{PageLocale}>
     */
    public static function otherPageLocales(): iterable
    {
        yield 'another locale' => [
            new PageLocale(
                Locale::fromIdentifier('de-DE'),
                isLoadedByWordPress: true,
            ),
        ];
        yield 'the same locale, which WordPress did not load' => [
            new PageLocale(
                Locale::fromIdentifier('uk'),
                isLoadedByWordPress: false,
            ),
        ];
    }

    #[Test]
    #[DataProvider('otherPageLocales')]
    public function tellsPageLocalesApart(PageLocale $other): void
    {
        $memo = new Memo();
        $result = Result::withValue('x');
        self::remember($memo, 'acme/a', 1, self::context([]), [], $result);

        self::assertNull(
            self::remembered($memo, 'acme/a', 1, new Context($other), []),
        );
        self::assertSame(
            $result,
            self::remembered($memo, 'acme/a', 1, self::context([]), []),
        );
    }

    #[Test]
    public function tellsRequestDataOfDifferentTypesApart(): void
    {
        $memo = new Memo();
        $values = ['1', 1, 1.0, true];

        foreach ($values as $i => $value) {
            self::remember(
                $memo,
                'acme/a',
                1,
                self::context(['k' => $value]),
                [],
                Result::withValue((string) $i),
            );
        }

        self::assertSame(
            ['0', '1', '2', '3'],
            array_map(
                static fn($value): ?string => self::remembered(
                    $memo,
                    'acme/a',
                    1,
                    self::context(['k' => $value]),
                    [],
                )?->value(),
                $values,
            ),
        );
    }

    #[Test]
    public function invalidatesTheArgumentsOfASourceForEverySiteAndContext(): void
    {
        $memo = new Memo();
        $result = Result::withoutValue(Reason::ValueNotFound);
        $id616 = ['field' => 'name', 'id' => '616'];
        $id617 = ['field' => 'name', 'id' => '617'];
        $german = new Context(
            new PageLocale(
                Locale::fromIdentifier('de-DE'),
                isLoadedByWordPress: false,
            ),
            ['k' => 'v'],
        );
        self::remember($memo, 'acme/a', 1, self::context([]), $id616, $result);
        self::remember($memo, 'acme/a', 2, $german, $id616, $result);
        self::remember($memo, 'acme/a', 1, self::context([]), $id617, $result);
        self::remember($memo, 'acme/b', 1, self::context([]), $id616, $result);

        $memo->invalidate('acme/a', [['id' => '616', 'field' => 'name']]);

        self::assertNull(
            self::remembered($memo, 'acme/a', 1, self::context([]), $id616),
        );
        self::assertNull(self::remembered($memo, 'acme/a', 2, $german, $id616));
        self::assertSame(
            $result,
            self::remembered($memo, 'acme/a', 1, self::context([]), $id617),
        );
        self::assertSame(
            $result,
            self::remembered($memo, 'acme/b', 1, self::context([]), $id616),
        );
    }

    /**
     * @return iterable<string, array{list<array<string, string>>, bool}>
     */
    public static function argumentSetsToInvalidate(): iterable
    {
        yield 'the same arguments' => [
            [['field' => 'name', 'id' => '7']],
            true,
        ];
        yield 'some of the arguments' => [[['id' => '7']], true];
        yield 'an empty set' => [[[]], true];
        yield 'one set of several' => [[['id' => '8'], ['id' => '7']], true];
        yield 'another value' => [[['id' => '8']], false];
        yield 'a value equal as a number' => [[['id' => '07']], false];
        yield 'an argument that the result lacks' => [
            [['id' => '7', 'meta' => 'name']],
            false,
        ];
        yield 'no sets' => [[], false];
    }

    /**
     * @param list<array<string, string>> $argumentSets
     */
    #[Test]
    #[DataProvider('argumentSetsToInvalidate')]
    public function invalidatesAResultWhoseArgumentsHoldEveryArgumentOfOneSet(
        array $argumentSets,
        bool $isInvalidated,
    ): void {
        $memo = new Memo();
        $arguments = ['field' => 'name', 'id' => '7'];
        $result = Result::withValue('x');
        $context = self::context([]);
        self::remember($memo, 'acme/a', 1, $context, $arguments, $result);

        $memo->invalidate('acme/a', $argumentSets);

        self::assertSame(
            $isInvalidated ? null : $result,
            self::remembered($memo, 'acme/a', 1, self::context([]), $arguments),
        );
    }

    #[Test]
    public function invalidatesEveryResultOfASourceForNull(): void
    {
        $memo = new Memo();
        $result = Result::withValue('x');
        $context = self::context([]);
        self::remember($memo, 'acme/a', 1, $context, ['id' => '1'], $result);
        self::remember($memo, 'acme/a', 2, $context, ['id' => '2'], $result);
        self::remember($memo, 'acme/b', 1, $context, ['id' => '1'], $result);

        $memo->invalidate('acme/a', null);

        self::assertNull(
            self::remembered($memo, 'acme/a', 1, $context, ['id' => '1']),
        );
        self::assertNull(
            self::remembered($memo, 'acme/a', 2, $context, ['id' => '2']),
        );
        self::assertSame(
            $result,
            self::remembered(
                $memo,
                'acme/b',
                1,
                self::context([]),
                ['id' => '1'],
            ),
        );
    }

    #[Test]
    public function invalidatesNothingOfASourceItDoesNotKnow(): void
    {
        $memo = new Memo();
        $result = Result::withValue('x');
        $context = self::context([]);
        self::remember($memo, 'acme/a', 1, $context, ['id' => '1'], $result);

        $memo->invalidate('acme/b', [['id' => '1']]);

        self::assertSame(
            $result,
            self::remembered(
                $memo,
                'acme/a',
                1,
                self::context([]),
                ['id' => '1'],
            ),
        );
    }

    /**
     * a read that began before a change may give the value from before it
     */
    #[Test]
    public function holdsNoResultWhoseEntryWasInvalidatedMeanwhile(): void
    {
        $memo = new Memo();
        $context = self::context([]);
        $changed = $memo->entry('acme/a', 1, $context, ['id' => '1']);
        $other = $memo->entry('acme/a', 1, $context, ['id' => '2']);
        $result = Result::withValue('x');

        $memo->invalidate('acme/a', [['id' => '1']]);
        $changed->remember($result);
        $other->remember($result);

        self::assertNull(
            self::remembered($memo, 'acme/a', 1, $context, ['id' => '1']),
        );
        self::assertSame(
            $result,
            self::remembered($memo, 'acme/a', 1, $context, ['id' => '2']),
        );
    }

    /**
     * @param array<string, scalar> $requestData
     */
    private static function context(array $requestData): Context
    {
        return new Context(
            new PageLocale(
                Locale::fromIdentifier('uk'),
                isLoadedByWordPress: true,
            ),
            $requestData,
        );
    }

    /**
     * @param array<string, string> $arguments
     */
    private static function remember(
        Memo $memo,
        string $source,
        int $siteId,
        Context $context,
        array $arguments,
        Result $result,
    ): void {
        $memo->entry($source, $siteId, $context, $arguments)
            ->remember($result);
    }

    /**
     * @param array<string, string> $arguments
     */
    private static function remembered(
        Memo $memo,
        string $source,
        int $siteId,
        Context $context,
        array $arguments,
    ): ?Result {
        return $memo->entry($source, $siteId, $context, $arguments)->result();
    }
}
