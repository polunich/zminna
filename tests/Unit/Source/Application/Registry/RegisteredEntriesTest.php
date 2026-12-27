<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Source\Application\Registry;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Source\Application\Formatter;
use Polunich\Zminna\Source\Application\Registry\IsolatedFormatter;
use Polunich\Zminna\Source\Application\Registry\IsolatedSource;
use Polunich\Zminna\Source\Application\Registry\RegisteredEntries;
use Polunich\Zminna\Source\Application\Registry\Registry;
use Polunich\Zminna\Source\Application\Report\Failure;
use Polunich\Zminna\Source\Application\Report\WrongUse;
use Polunich\Zminna\Source\Application\Source;
use Polunich\Zminna\Source\Domain\Description\Description;
use Polunich\Zminna\Source\Domain\Formatting\Formatting;
use Polunich\Zminna\Source\Domain\Lookup\Lookup;
use Polunich\Zminna\Source\Domain\Lookup\Result;
use Polunich\Zminna\Tests\Extensions;
use Polunich\Zminna\Tests\Unit\Shared\Application\LifecycleStub;
use Polunich\Zminna\Tests\Unit\Source\Application\FormatterSpy;
use Polunich\Zminna\Tests\Unit\Source\Application\HooksSpy;
use Polunich\Zminna\Tests\Unit\Source\Application\Report\FailureReportsSpy;
use Polunich\Zminna\Tests\Unit\Source\Application\Report\WrongUseReportsSpy;
use Polunich\Zminna\Tests\Unit\Source\Application\SourceSpy;

final class RegisteredEntriesTest extends TestCase
{
    private const FUNCTION_NAME = Registry::class . '::registerSource';

    private const FORMATTER_FUNCTION_NAME
        = Registry::class . '::registerFormatter';

    private LifecycleStub $lifecycle;

    private HooksSpy $hooks;

    private WrongUseReportsSpy $wrongUseReports;

    private FailureReportsSpy $failureReports;

    protected function setUp(): void
    {
        $this->lifecycle = new LifecycleStub();
        $this->hooks = new HooksSpy();
        $this->wrongUseReports = new WrongUseReportsSpy();
        $this->failureReports = new FailureReportsSpy();
    }

    #[Test]
    public function givesNoSourceAndFiresNothingBeforeInit(): void
    {
        $this->lifecycle->hasCompletedInit = false;

        $sources = $this->registeredEntries()->sources();

        self::assertNull($sources);
        self::assertSame(0, $this->hooks->fireRegisterCount);
        self::assertSame([], $this->wrongUseReports->wrongUses);
    }

    #[Test]
    public function firesTheActionOnceAfterInit(): void
    {
        $this->lifecycle->hasCompletedInit = false;
        $registeredEntries = $this->registeredEntries();
        $registeredEntries->sources();
        $this->lifecycle->hasCompletedInit = true;

        $registeredEntries->sources();
        $registeredEntries->sources();

        self::assertSame(1, $this->hooks->fireRegisterCount);
    }

    #[Test]
    public function givesTheBuiltInSourcesAndTheCustomOnes(): void
    {
        $this->registerSources(
            SourceSpy::echoing('petstore/pet'),
            SourceSpy::echoing('my-plugin2/pet-photo'),
        );

        $sources = $this
            ->registeredEntries([SourceSpy::echoing('post')])
            ->sources();

        self::assertSame(
            [
                'post' => 'post',
                'petstore/pet' => 'petstore/pet',
                'my-plugin2/pet-photo' => 'my-plugin2/pet-photo',
            ],
            self::names($sources),
        );
        self::assertSame([], $this->wrongUseReports->wrongUses);
    }

    #[Test]
    public function refusesANameThatNoRegisteredSourceMayHave(): void
    {
        $this->registerSources(SourceSpy::echoing('pet'));

        $sources = $this->registeredEntries()->sources();

        self::assertSame([], $sources);
        self::assertSame(
            [[
                self::FUNCTION_NAME,
                WrongUse::InvalidCustomSourceName,
                [SourceSpy::class, 'pet'],
            ]],
            $this->wrongUseReports->wrongUses,
        );
    }

    #[Test]
    public function keepsTheFirstSourceOfAName(): void
    {
        $this->registerSources(
            SourceSpy::echoing('petstore/pet', ['first']),
            SourceSpy::echoing('petstore/pet', ['second']),
        );

        $sources = $this->registeredEntries()->sources() ?? [];

        self::assertSame(['petstore/pet'], array_keys($sources));
        self::assertSame(
            ['first'],
            $sources['petstore/pet']->requestDataKeys(),
        );
        self::assertSame(
            [[
                self::FUNCTION_NAME,
                WrongUse::TakenSourceName,
                [SourceSpy::class, 'petstore/pet', SourceSpy::class],
            ]],
            $this->wrongUseReports->wrongUses,
        );
    }

    #[Test]
    public function refusesARegistrationAfterTheAction(): void
    {
        $kept = null;
        $this->hooks->listeners[] = static function (
            Registry $registry,
        ) use (&$kept): void {
            $kept = $registry;
        };
        $registeredEntries = $this->registeredEntries();
        $registeredEntries->sources();
        self::assertInstanceOf(Registry::class, $kept);

        $kept->registerSource(SourceSpy::echoing('acme/late'));

        self::assertSame([], $registeredEntries->sources());
        self::assertSame(
            [[
                self::FUNCTION_NAME,
                WrongUse::LateSourceRegistration,
                [SourceSpy::class],
            ]],
            $this->wrongUseReports->wrongUses,
        );
    }

    #[Test]
    public function keepsTheSourcesRegisteredBeforeAListenerThrew(): void
    {
        $this->registerSources(SourceSpy::echoing('acme/a'));
        $this->hooks->listeners[] = static function (): void {
            throw new \RuntimeException('no database.');
        };
        $this->hooks->listeners[] = static function (
            Registry $registry,
        ): void {
            $registry->registerSource(SourceSpy::echoing('acme/b'));
        };
        $registeredEntries = $this->registeredEntries([
            SourceSpy::echoing('post'),
        ]);

        $sources = $registeredEntries->sources();

        self::assertSame(
            ['post' => 'post', 'acme/a' => 'acme/a'],
            self::names($sources),
        );
        self::assertSame($sources, $registeredEntries->sources());
        self::assertSame(1, $this->hooks->fireRegisterCount);
        self::assertSame(
            [[
                RegisteredEntries::class . '::sources',
                Failure::ListenerThrew,
                ['RuntimeException', 'no database.'],
            ]],
            $this->failureReports->failures,
        );
    }

    #[Test]
    public function refusesRegistrationsAfterAListenerThrew(): void
    {
        $kept = null;
        $this->hooks->listeners[] = static function (
            Registry $registry,
        ) use (&$kept): void {
            $kept = $registry;
            throw new \RuntimeException('failed.');
        };
        $registeredEntries = $this->registeredEntries();
        $registeredEntries->sources();
        self::assertInstanceOf(Registry::class, $kept);

        $kept->registerSource(SourceSpy::echoing('acme/late'));

        self::assertSame([], $registeredEntries->sources());
        self::assertSame(
            [[
                self::FUNCTION_NAME,
                WrongUse::LateSourceRegistration,
                [SourceSpy::class],
            ]],
            $this->wrongUseReports->wrongUses,
        );
    }

    #[Test]
    public function refusesOnlyTheSourceWhoseNameThrows(): void
    {
        $source = new class implements Source {
            public function name(): string
            {
                throw new \LogicException('no name.');
            }

            public function requestDataKeys(): array
            {
                return [];
            }

            public function results(Lookup $lookup): array
            {
                return [];
            }
        };
        $this->registerSources(
            SourceSpy::echoing('acme/a'),
            $source,
            SourceSpy::echoing('acme/b'),
        );

        $sources = $this->registeredEntries()->sources();

        self::assertSame(
            ['acme/a' => 'acme/a', 'acme/b' => 'acme/b'],
            self::names($sources),
        );
        self::assertSame(
            [[
                get_debug_type($source) . '::name',
                Failure::SourceThrew,
                ['LogicException', 'no name.'],
            ]],
            $this->failureReports->failures,
        );
    }

    /**
     * what a formatter declares is kept under the object given for it:
     * another object at each read would have the formatter asked again
     */
    #[Test]
    public function givesTheSameObjectForASourceOrAFormatterAtEachRead(
    ): void {
        $this->registerSources(SourceSpy::echoing('acme/price'));
        $this->registerFormatters(FormatterSpy::bracketing('acme/price'));
        $registeredEntries = $this->registeredEntries(
            [SourceSpy::echoing('post')],
            [FormatterSpy::bracketing('number')],
        );

        $sources = $registeredEntries->sources();
        $formatters = $registeredEntries->formatters();

        self::assertSame($sources, $registeredEntries->sources());
        self::assertSame($formatters, $registeredEntries->formatters());
    }

    /**
     * @return iterable<string, array{list<string>, string}>
     */
    public static function wrongBuiltInSourceNames(): iterable
    {
        yield 'namespace' => [['acme/post'], '"acme/post"'];
        yield 'repeated' => [['post', 'post'], '"post"'];
        yield 'markup' => [
            ['<b>post</b>'],
            '"\u003Cb\u003Epost\u003C/b\u003E"',
        ];
    }

    /**
     * @param list<string> $names
     */
    #[Test]
    #[DataProvider('wrongBuiltInSourceNames')]
    public function refusesABuiltInSourceUnderAWrongName(
        array $names,
        string $quotedName,
    ): void {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(
            $quotedName . ' cannot name a built-in source.',
        );

        $this->registeredEntries(array_map(SourceSpy::echoing(...), $names));
    }

    #[Test]
    public function givesNoFormatterBeforeInit(): void
    {
        $this->lifecycle->hasCompletedInit = false;

        $formatters = $this->registeredEntries()->formatters();

        self::assertNull($formatters);
        self::assertSame(0, $this->hooks->fireRegisterCount);
        self::assertSame([], $this->wrongUseReports->wrongUses);
    }

    #[Test]
    public function givesTheBuiltInFormattersThenTheCustomOnesInTheirOrder(
    ): void {
        $this->registerFormatters(
            FormatterSpy::bracketing('acme/price'),
            FormatterSpy::bracketing('acme/range'),
        );

        $formatters = $this
            ->registeredEntries([], [FormatterSpy::bracketing('number')])
            ->formatters();

        self::assertSame(
            [
                'number' => 'number',
                'acme/price' => 'acme/price',
                'acme/range' => 'acme/range',
            ],
            self::names($formatters),
        );
        self::assertSame([], $this->wrongUseReports->wrongUses);
    }

    #[Test]
    public function firesTheActionOnceForSourcesAndFormatters(): void
    {
        $registeredEntries = $this->registeredEntries();

        $registeredEntries->formatters();
        $registeredEntries->sources();
        $registeredEntries->formatters();

        self::assertSame(1, $this->hooks->fireRegisterCount);
    }

    #[Test]
    public function letsASourceAndAFormatterShareAName(): void
    {
        $source = SourceSpy::echoing('acme/price');
        $formatter = FormatterSpy::bracketing('acme/price');
        $this->hooks->listeners[] = static function (
            Registry $registry,
        ) use ($source, $formatter): void {
            $registry->registerSource($source);
            $registry->registerFormatter($formatter);
        };
        $registeredEntries = $this->registeredEntries();

        self::assertSame(
            ['acme/price' => 'acme/price'],
            self::names($registeredEntries->sources()),
        );
        self::assertSame(
            ['acme/price' => 'acme/price'],
            self::names($registeredEntries->formatters()),
        );
        self::assertSame([], $this->wrongUseReports->wrongUses);
    }

    #[Test]
    public function refusesANameThatNoRegisteredFormatterMayHave(): void
    {
        $this->registerFormatters(
            FormatterSpy::bracketing('price'),
        );

        $formatters = $this->registeredEntries()->formatters();

        self::assertSame([], $formatters);
        self::assertSame(
            [[
                self::FORMATTER_FUNCTION_NAME,
                WrongUse::InvalidCustomFormatterName,
                [FormatterSpy::class, 'price'],
            ]],
            $this->wrongUseReports->wrongUses,
        );
    }

    #[Test]
    public function keepsTheFirstFormatterOfAName(): void
    {
        $this->registerFormatters(
            FormatterSpy::bracketing('acme/price', [\Stringable::class]),
            FormatterSpy::bracketing('acme/price', [\Countable::class]),
        );

        $formatters = $this->registeredEntries()->formatters();

        self::assertSame(
            ['acme/price' => [\Stringable::class]],
            self::types($formatters),
        );
        self::assertSame(
            [[
                self::FORMATTER_FUNCTION_NAME,
                WrongUse::TakenFormatterName,
                [FormatterSpy::class, 'acme/price', FormatterSpy::class],
            ]],
            $this->wrongUseReports->wrongUses,
        );
    }

    #[Test]
    public function refusesAFormatterRegistrationAfterTheAction(): void
    {
        $kept = null;
        $this->hooks->listeners[] = static function (
            Registry $registry,
        ) use (&$kept): void {
            $kept = $registry;
        };
        $registeredEntries = $this->registeredEntries();
        $registeredEntries->formatters();
        self::assertInstanceOf(Registry::class, $kept);

        $kept->registerFormatter(FormatterSpy::bracketing('acme/late'));

        self::assertSame([], $registeredEntries->formatters());
        self::assertSame(
            [[
                self::FORMATTER_FUNCTION_NAME,
                WrongUse::LateFormatterRegistration,
                [FormatterSpy::class],
            ]],
            $this->wrongUseReports->wrongUses,
        );
    }

    #[Test]
    public function keepsTheFormattersRegisteredBeforeAListenerThrew(): void
    {
        $this->registerFormatters(
            FormatterSpy::bracketing('acme/a'),
        );
        $this->hooks->listeners[] = static function (): void {
            throw new \RuntimeException('no database.');
        };
        $registeredEntries = $this->registeredEntries(
            [],
            [FormatterSpy::bracketing('number')],
        );

        $formatters = $registeredEntries->formatters();

        self::assertSame(
            ['number' => 'number', 'acme/a' => 'acme/a'],
            self::names($formatters),
        );
        self::assertSame(
            [[
                RegisteredEntries::class . '::formatters',
                Failure::ListenerThrew,
                ['RuntimeException', 'no database.'],
            ]],
            $this->failureReports->failures,
        );
    }

    #[Test]
    public function refusesOnlyTheFormatterWhoseNameThrows(): void
    {
        $throwing = self::formatterWhoseNameThrows();
        $before = FormatterSpy::bracketing('acme/a');
        $after = FormatterSpy::bracketing('acme/b');
        $this->registerFormatters(
            $before,
            $throwing,
            $after,
        );

        $formatters = $this->registeredEntries()->formatters();

        self::assertSame(
            ['acme/a' => 'acme/a', 'acme/b' => 'acme/b'],
            self::names($formatters),
        );
        self::assertSame(
            [[
                get_debug_type($throwing) . '::name',
                Failure::FormatterThrew,
                ['LogicException', 'no name.'],
            ]],
            $this->failureReports->failures,
        );
    }

    /**
     * @return iterable<string, array{list<string>, string}>
     */
    public static function wrongBuiltInFormatterNames(): iterable
    {
        yield 'namespace' => [['acme/number'], '"acme/number"'];
        yield 'repeated' => [['number', 'number'], '"number"'];
    }

    /**
     * @param list<string> $names
     */
    #[Test]
    #[DataProvider('wrongBuiltInFormatterNames')]
    public function refusesABuiltInFormatterUnderAWrongName(
        array $names,
        string $quotedName,
    ): void {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(
            $quotedName . ' cannot name a built-in formatter.',
        );

        new RegisteredEntries(
            $this->lifecycle,
            $this->hooks,
            Extensions::calls(),
            $this->wrongUseReports,
            $this->failureReports,
            [],
            array_map(
                static fn(string $name): FormatterSpy
                    => FormatterSpy::bracketing($name),
                $names,
            ),
        );
    }

    #[Test]
    public function givesTheFilterTheFormattersOnceInTheirOrder(): void
    {
        $number = FormatterSpy::bracketing('number');
        $price = FormatterSpy::bracketing('acme/price');
        $this->registerFormatters($price);
        $registeredEntries = $this->registeredEntries([], [$number]);

        $registeredEntries->formatters();
        $registeredEntries->formatters();

        self::assertSame([[$number, $price]], $this->hooks->formattersArguments);
    }

    /**
     * a listener may show a tag, such as in the title of a post,
     * before another listener registers its formatter
     */
    #[Test]
    public function keepsAFormatterRegisteredAfterAListenerReadThem(): void
    {
        $before = FormatterSpy::bracketing('acme/before');
        $after = FormatterSpy::bracketing('acme/after');
        $this->registerFormatters($before);
        $registeredEntries = $this->registeredEntries();
        $inside = null;
        $this->hooks->listeners[] = static function () use (
            $registeredEntries,
            &$inside,
        ): void {
            $inside = $registeredEntries->formatters();
        };
        $this->hooks->listeners[] = static function (
            Registry $registry,
        ) use ($after): void {
            $registry->registerFormatter($after);
        };

        $formatters = $registeredEntries->formatters();

        self::assertSame(
            ['acme/before' => 'acme/before'],
            self::names($inside),
        );
        self::assertSame(
            ['acme/before' => 'acme/before', 'acme/after' => 'acme/after'],
            self::names($formatters),
        );
        self::assertSame([[$before, $after]], $this->hooks->formattersArguments);
    }

    /**
     * the filter that threw has given no order,
     * so the next read asks it again
     */
    #[Test]
    public function appliesTheFilterAgainAfterItThrew(): void
    {
        $this->registerFormatters(
            FormatterSpy::bracketing('acme/first'),
            FormatterSpy::bracketing('acme/second'),
        );
        $registeredEntries = $this->registeredEntries();
        $this->hooks->formatters = static function (): never {
            throw new \RuntimeException('no database.');
        };

        try {
            $registeredEntries->formatters();
            self::fail('the filter did not throw.');
        } catch (\RuntimeException) {
        }

        $this->hooks->formatters = array_reverse(...);

        self::assertSame(
            ['acme/second' => 'acme/second', 'acme/first' => 'acme/first'],
            self::names($registeredEntries->formatters()),
        );
    }

    #[Test]
    public function givesTheRegisteredFormattersToACallbackOfTheFilter(): void
    {
        $first = FormatterSpy::bracketing('acme/first');
        $second = FormatterSpy::bracketing('acme/second');
        $this->registerFormatters($first, $second);
        $registeredEntries = $this->registeredEntries();
        $inside = null;
        $this->hooks->formatters = static function (
            array $formatters,
        ) use ($registeredEntries, &$inside): array {
            $inside = $registeredEntries->formatters();

            return array_reverse($formatters);
        };

        $formatters = $registeredEntries->formatters();

        self::assertSame(
            ['acme/first' => 'acme/first', 'acme/second' => 'acme/second'],
            self::names($inside),
        );
        self::assertSame(
            ['acme/second' => 'acme/second', 'acme/first' => 'acme/first'],
            self::names($formatters),
        );
        self::assertSame($formatters, $registeredEntries->formatters());
        self::assertCount(1, $this->hooks->formattersArguments);
    }

    #[Test]
    public function takesTheFormattersThatTheFilterGivesInItsOrder(): void
    {
        $number = FormatterSpy::bracketing('number');
        $price = FormatterSpy::bracketing('acme/price');
        $date = FormatterSpy::bracketing('date');
        $this->registerFormatters($price);
        $this->hooks->formatters = static fn(array $formatters): array
            => [$date, ...array_reverse($formatters)];

        $formatters = $this->registeredEntries([], [$number])->formatters();

        self::assertSame(
            ['date' => 'date', 'acme/price' => 'acme/price', 'number' => 'number'],
            self::names($formatters),
        );
        self::assertSame([], $this->wrongUseReports->wrongUses);
    }

    /**
     * a site leaves a formatter out with `array_filter()`,
     * which leaves a gap in the keys
     */
    #[Test]
    public function takesTheFormattersOfTheFilterUnderAnyKeys(): void
    {
        $this->hooks->formatters = static fn(array $formatters): array
            => [
                1 => FormatterSpy::bracketing('acme/price'),
                'last' => FormatterSpy::bracketing('date'),
            ];

        $formatters = $this->registeredEntries([], [])->formatters();

        self::assertSame(
            ['acme/price' => 'acme/price', 'date' => 'date'],
            self::names($formatters),
        );
        self::assertSame([], $this->wrongUseReports->wrongUses);
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function nonArrays(): iterable
    {
        yield 'string' => ['number', 'string'];
        yield 'null' => [null, 'null'];
    }

    #[Test]
    #[DataProvider('nonArrays')]
    public function keepsTheRegisteredFormattersWhenTheFilterGivesNoArray(
        mixed $filtered,
        string $type,
    ): void {
        $number = FormatterSpy::bracketing('number', [\Stringable::class]);
        $this->hooks->formatters = static fn(): mixed => $filtered;

        $formatters = $this->registeredEntries([], [$number])->formatters();

        self::assertSame(
            ['number' => [\Stringable::class]],
            self::types($formatters),
        );
        self::assertSame(
            [[
                RegisteredEntries::class . '::formatters',
                WrongUse::NonArrayFormatters,
                [$type],
            ]],
            $this->wrongUseReports->wrongUses,
        );
    }

    /**
     * @return iterable<string, array{
     *     \Closure(FormatterSpy): mixed,
     *     WrongUse,
     *     list<string>,
     * }>
     */
    public static function wrongEntries(): iterable
    {
        yield 'no formatter' => [
            static fn(): string => 'number',
            WrongUse::InvalidFormattersEntry,
            ['string'],
        ];
        yield 'name of another' => [
            static fn(FormatterSpy $number): FormatterSpy => $number,
            WrongUse::RepeatedFormattersEntry,
            [FormatterSpy::class, 'number'],
        ];
        yield 'name that no formatter may have' => [
            static fn(): FormatterSpy => FormatterSpy::bracketing('acme/a--b'),
            WrongUse::InvalidFormattersEntryName,
            [FormatterSpy::class, 'acme/a--b'],
        ];
    }

    /**
     * @param \Closure(FormatterSpy): mixed $entry
     * @param list<string> $arguments
     */
    #[Test]
    #[DataProvider('wrongEntries')]
    public function leavesOutAWrongEntryOfTheFilter(
        \Closure $entry,
        WrongUse $wrongUse,
        array $arguments,
    ): void {
        $number = FormatterSpy::bracketing('number');
        $last = FormatterSpy::bracketing('acme/last');
        $this->hooks->formatters = static fn(array $formatters): array
            => [...$formatters, $entry($number), $last];

        $formatters = $this->registeredEntries([], [$number])->formatters();

        self::assertSame(
            ['number' => 'number', 'acme/last' => 'acme/last'],
            self::names($formatters),
        );
        self::assertSame(
            [[
                RegisteredEntries::class . '::formatters',
                $wrongUse,
                $arguments,
            ]],
            $this->wrongUseReports->wrongUses,
        );
    }

    #[Test]
    public function leavesOutAnEntryOfTheFilterWhoseNameThrows(): void
    {
        $number = FormatterSpy::bracketing('number');
        $throwing = self::formatterWhoseNameThrows();
        $this->hooks->formatters = static fn(array $formatters): array
            => [$throwing, ...$formatters];

        $formatters = $this->registeredEntries([], [$number])->formatters();

        self::assertSame(['number' => 'number'], self::names($formatters));
        self::assertSame([], $this->wrongUseReports->wrongUses);
        self::assertSame(
            [[
                get_debug_type($throwing) . '::name',
                Failure::FormatterThrew,
                ['LogicException', 'no name.'],
            ]],
            $this->failureReports->failures,
        );
    }

    private static function formatterWhoseNameThrows(): Formatter
    {
        return new class implements Formatter {
            public function name(): string
            {
                throw new \LogicException('no name.');
            }

            public function types(): array
            {
                return [];
            }

            public function description(): Description
            {
                return new Description('none');
            }

            public function format(Formatting $formatting): Result
            {
                return Result::withValue('');
            }
        };
    }

    /**
     * what each of the given sources or formatters gives as its name,
     * by the name that the registry holds it under
     *
     * @param array<array-key, IsolatedSource|IsolatedFormatter>|null $given
     *
     * @return array<array-key, string>|null
     */
    private static function names(?array $given): ?array
    {
        if ($given === null) {
            return null;
        }

        return array_map(
            static fn(IsolatedSource|IsolatedFormatter $one): string
                => $one->name(),
            $given,
        );
    }

    /**
     * what each of the given formatters gives as its types, by its name:
     * formatters of one name differ by them
     *
     * @param array<array-key, IsolatedFormatter>|null $given
     *
     * @return array<array-key, list<class-string>>|null
     */
    private static function types(?array $given): ?array
    {
        if ($given === null) {
            return null;
        }

        return array_map(
            static fn(IsolatedFormatter $formatter): array
                => $formatter->types(),
            $given,
        );
    }

    private function registerFormatters(Formatter ...$formatters): void
    {
        $this->hooks->listeners[] = static function (
            Registry $registry,
        ) use ($formatters): void {
            foreach ($formatters as $formatter) {
                $registry->registerFormatter($formatter);
            }
        };
    }

    private function registerSources(Source ...$sources): void
    {
        $this->hooks->listeners[] = static function (
            Registry $registry,
        ) use ($sources): void {
            foreach ($sources as $source) {
                $registry->registerSource($source);
            }
        };
    }

    /**
     * @param list<Source> $builtInSources
     * @param list<Formatter> $builtInFormatters
     */
    private function registeredEntries(
        array $builtInSources = [],
        array $builtInFormatters = [],
    ): RegisteredEntries {
        return new RegisteredEntries(
            $this->lifecycle,
            $this->hooks,
            Extensions::calls(),
            $this->wrongUseReports,
            $this->failureReports,
            $builtInSources,
            $builtInFormatters,
        );
    }
}
