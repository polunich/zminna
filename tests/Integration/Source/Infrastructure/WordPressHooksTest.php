<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Infrastructure;

use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Domain\PageLocale;
use Polunich\Zminna\Shared\Infrastructure\WordPressCurrentHooks;
use Polunich\Zminna\Shared\Infrastructure\WordPressLifecycle;
use Polunich\Zminna\Source\Application\Registry\RegisteredEntries;
use Polunich\Zminna\Source\Application\Registry\Registry;
use Polunich\Zminna\Source\Domain\Formatting\Decimal;
use Polunich\Zminna\Source\Domain\Lookup\ArgumentSet;
use Polunich\Zminna\Source\Infrastructure\Formatting\DateTimeFieldSet;
use Polunich\Zminna\Source\Infrastructure\Formatting\DateTimeFormatter;
use Polunich\Zminna\Source\Infrastructure\Formatting\DecimalFormatter;
use Polunich\Zminna\Source\Infrastructure\Formatting\IcuDates;
use Polunich\Zminna\Source\Infrastructure\Formatting\IcuLocales;
use Polunich\Zminna\Source\Infrastructure\Formatting\IcuNumberingSystems;
use Polunich\Zminna\Source\Infrastructure\Formatting\IcuNumbers;
use Polunich\Zminna\Source\Infrastructure\Formatting\WordPressNumbers;
use Polunich\Zminna\Source\Infrastructure\WordPressFailureReports;
use Polunich\Zminna\Source\Infrastructure\WordPressHooks;
use Polunich\Zminna\Source\Infrastructure\WordPressWrongUseReports;
use Polunich\Zminna\Tests\Extensions;
use Polunich\Zminna\Tests\Integration\ActionSpy;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

final class WordPressHooksTest extends WordPressTestCase
{
    #[Test]
    public function firesTheActionThatRegistersWithTheRegistry(): void
    {
        $hooks = new WordPressHooks(new WordPressCurrentHooks());
        $registry = new Registry(new RegisteredEntries(
            new WordPressLifecycle(),
            $hooks,
            Extensions::calls(),
            new WordPressWrongUseReports(),
            new WordPressFailureReports(),
            [],
        ));
        $givenRegistries = [];
        add_action(
            'zminna_register',
            static function (
                Registry $registry,
            ) use (&$givenRegistries): void {
                $givenRegistries[] = $registry;
            },
        );

        $hooks->fireRegister($registry);

        self::assertSame([$registry], $givenRegistries);
    }

    /**
     * WordPress keeps the action whose listener threw as the current hook,
     * even once the error is caught
     */
    #[Test]
    public function leavesTheFilterAroundAListenerThatThrowsCurrent(): void
    {
        $hooks = new WordPressHooks(new WordPressCurrentHooks());
        $registry = new Registry(new RegisteredEntries(
            new WordPressLifecycle(),
            $hooks,
            Extensions::calls(),
            new WordPressWrongUseReports(),
            new WordPressFailureReports(),
            [],
        ));
        add_action('zminna_register', static function (): never {
            throw new \RuntimeException('thrown');
        });
        add_filter(
            'test_around',
            static function () use ($hooks, $registry): string {
                try {
                    $hooks->fireRegister($registry);
                } catch (\RuntimeException) {
                    // the current filter is read once the error is caught
                }

                return current_filter();
            },
        );

        self::assertSame('test_around', apply_filters('test_around', ''));
    }

    #[Test]
    public function firesTheActionOfChangedValuesWithTheChange(): void
    {
        $spy = new ActionSpy();
        add_action('zminna_values_changed', $spy->record(...), 10, 2);
        $argumentSets = [new ArgumentSet(['id' => '10'])];

        (new WordPressHooks(new WordPressCurrentHooks()))
            ->fireValuesChanged('acme/pets', $argumentSets);
        (new WordPressHooks(new WordPressCurrentHooks()))
            ->fireValuesChanged('acme/pets', null);

        self::assertSame(
            [['acme/pets', $argumentSets], ['acme/pets', null]],
            $spy->calls,
        );
    }

    #[Test]
    public function givesTheFormattersWithoutAFilter(): void
    {
        $formatters = [self::decimalFormatter()];

        self::assertSame(
            $formatters,
            (new WordPressHooks(new WordPressCurrentHooks()))
                ->formatters($formatters),
        );
    }

    #[Test]
    public function givesWhatTheFilterOfFormattersReturns(): void
    {
        $number = self::decimalFormatter();
        $date = new DateTimeFormatter(
            DateTimeFieldSet::Date,
            new IcuLocales(),
            new IcuDates(
                new IcuNumberingSystems(new WordPressFailureReports()),
            ),
            self::coreLocale(),
            new WordPressFailureReports(),
        );
        $givenFormatters = [];
        add_filter(
            'zminna_formatters',
            static function (array $formatters) use (
                &$givenFormatters,
                $date,
            ): array {
                $givenFormatters[] = $formatters;

                return [$date, ...$formatters];
            },
        );

        $formatters = (new WordPressHooks(new WordPressCurrentHooks()))
            ->formatters([$number]);

        self::assertSame([[$number]], $givenFormatters);
        self::assertSame([$date, $number], $formatters);
    }

    #[Test]
    public function givesTheTextOfAValueWithoutAFilter(): void
    {
        $text = (new WordPressHooks(new WordPressCurrentHooks()))->valueText(
            '5',
            new Decimal('5'),
            'post',
            new ArgumentSet(['id' => '1']),
            new PageLocale(
                Locale::fromIdentifier('uk'),
                isLoadedByWordPress: true,
            ),
        );

        self::assertSame('5', $text);
    }

    #[Test]
    public function givesWhatTheFilterOfTheValueTextReturns(): void
    {
        $number = new Decimal('5');
        $argumentSet = new ArgumentSet(['id' => '1']);
        $locale = new PageLocale(
            Locale::fromIdentifier('uk'),
            isLoadedByWordPress: true,
        );
        $givenArguments = [];
        add_filter(
            'zminna_value_text',
            static function (string $text, mixed ...$rest) use (
                &$givenArguments,
            ): string {
                $givenArguments[] = [$text, ...$rest];

                return $text . '!';
            },
            10,
            5,
        );

        $text = (new WordPressHooks(new WordPressCurrentHooks()))->valueText(
            '5',
            $number,
            'post',
            $argumentSet,
            $locale,
        );

        self::assertSame('5!', $text);
        self::assertSame(
            [['5', $number, 'post', $argumentSet, $locale]],
            $givenArguments,
        );
    }

    #[Test]
    public function givesTheQueryParametersWithoutAFilter(): void
    {
        self::assertSame(
            ['status' => 'sold'],
            (new WordPressHooks(new WordPressCurrentHooks()))
                ->requestData(['status' => 'sold']),
        );
    }

    #[Test]
    public function givesWhatTheFilterOfRequestDataReturns(): void
    {
        add_filter(
            'zminna_request_data',
            static fn(array $data): array => [...$data, 'currency' => 'UAH'],
        );

        self::assertSame(
            ['status' => 'sold', 'currency' => 'UAH'],
            (new WordPressHooks(new WordPressCurrentHooks()))
                ->requestData(['status' => 'sold']),
        );
    }

    private static function decimalFormatter(): DecimalFormatter
    {
        $icuLocales = new IcuLocales();
        $icuNumbers = new IcuNumbers(
            new IcuNumberingSystems(new WordPressFailureReports()),
        );
        $coreLocale = self::coreLocale();

        return new DecimalFormatter(
            $icuLocales,
            $icuNumbers,
            new WordPressNumbers($icuLocales, $icuNumbers, $coreLocale),
            $coreLocale,
            new WordPressFailureReports(),
        );
    }
}
