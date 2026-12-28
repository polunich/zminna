<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Source\Application\Reading;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Source\Application\Formatter;
use Polunich\Zminna\Source\Application\Reading\FormatResult;
use Polunich\Zminna\Source\Application\Registry\FormatterDeclarations;
use Polunich\Zminna\Source\Application\Registry\RegisteredEntries;
use Polunich\Zminna\Source\Application\Report\Failure;
use Polunich\Zminna\Source\Application\Report\WrongUse;
use Polunich\Zminna\Source\Domain\Description\Choice;
use Polunich\Zminna\Source\Domain\Description\Description;
use Polunich\Zminna\Source\Domain\Description\Parameter;
use Polunich\Zminna\Source\Domain\Formatting\Decimal;
use Polunich\Zminna\Source\Domain\Formatting\Formatting;
use Polunich\Zminna\Source\Domain\Lookup\ArgumentSet;
use Polunich\Zminna\Source\Domain\Lookup\Reason;
use Polunich\Zminna\Source\Domain\Lookup\Result;
use Polunich\Zminna\Tag\Domain\Tag;
use Polunich\Zminna\Tests\Extensions;
use Polunich\Zminna\Tests\Unit\Shared\Application\LifecycleStub;
use Polunich\Zminna\Tests\Unit\Source\Application\FormatterSpy;
use Polunich\Zminna\Tests\Unit\Source\Application\HooksSpy;
use Polunich\Zminna\Tests\Unit\Source\Application\Report\FailureReportsSpy;
use Polunich\Zminna\Tests\Unit\Source\Application\Report\WrongUseReportsSpy;

final class FormatResultTest extends TestCase
{
    private LifecycleStub $lifecycle;

    private HooksSpy $hooks;

    private WrongUseReportsSpy $wrongUseReports;

    private FailureReportsSpy $failureReports;

    private PlaceholderReplacerFake $placeholderReplacer;

    protected function setUp(): void
    {
        $this->lifecycle = new LifecycleStub();
        $this->hooks = new HooksSpy();
        $this->wrongUseReports = new WrongUseReportsSpy();
        $this->failureReports = new FailureReportsSpy();
        $this->placeholderReplacer = new PlaceholderReplacerFake();
    }

    #[Test]
    public function showsTextAsItIsWithoutAFormatter(): void
    {
        $result = $this->formatResult()(
            Result::withValue('rabbit'),
            self::tag(),
            new Locale('uk', isLoadedByWordPress: true),
        );

        self::assertSame('rabbit', $result->value());
    }

    #[Test]
    public function keepsAResultWithoutAValueAndAppliesNoFilter(): void
    {
        $result = Result::withoutValue(Reason::ValueNotFound);

        $formatted = $this->formatResult()(
            $result,
            self::tag(),
            new Locale('uk', isLoadedByWordPress: true),
        );

        self::assertSame($result, $formatted);
        self::assertSame([], $this->hooks->valueTextArguments);
    }

    #[Test]
    public function refusesArgumentsOfNoFormatterForText(): void
    {
        $result = $this->formatResult()(
            Result::withValue('5'),
            self::tag(null, ['decimals' => '2']),
            new Locale('uk', isLoadedByWordPress: true),
        );

        self::assertSame(Reason::ArgumentsInvalid, $result->reason());
    }

    #[Test]
    public function formatsTextThroughTheFormatterThatTheTagNames(): void
    {
        $formatter = FormatterSpy::bracketing(
            'price',
            [Decimal::class],
            new Description('price', [new Parameter('decimals', 'digits')]),
        );

        $result = $this->formatResult($formatter)(
            Result::withValue('5'),
            self::tag('price', ['decimals' => '2']),
            new Locale('uk', isLoadedByWordPress: true),
        );

        self::assertSame('[5 decimals=2 uk]', $result->value());
    }

    /**
     * the locale tells the formatter whether WordPress translates
     * the request in it
     */
    #[Test]
    public function givesTheFormatterTheLocaleOfTheRead(): void
    {
        $formatter = FormatterSpy::bracketing('price');
        $locale = new Locale('uk', isLoadedByWordPress: false);

        $this->formatResult($formatter)(
            Result::withValue('5'),
            self::tag('price'),
            $locale,
        );

        self::assertSame(
            [$locale],
            array_map(
                static fn(Formatting $formatting): Locale
                    => $formatting->locale(),
                $formatter->formattings,
            ),
        );
    }

    #[Test]
    public function givesFormatterNotRegisteredForAFormatterOfNoName(): void
    {
        $result = $this->formatResult(FormatterSpy::bracketing('price'))(
            Result::withValue('5'),
            self::tag('cost'),
            new Locale('uk', isLoadedByWordPress: true),
        );

        self::assertSame(Reason::FormatterNotRegistered, $result->reason());
    }

    #[Test]
    public function givesValueNotFormattedForATypedValueOfNoTypeOfTheFormatter(
    ): void {
        $formatter = FormatterSpy::bracketing(
            'date',
            [\DateTimeInterface::class],
        );

        $result = $this->formatResult($formatter)(
            Result::withTypedValue(new Decimal('5')),
            self::tag('date'),
            new Locale('uk', isLoadedByWordPress: true),
        );

        self::assertSame(Reason::ValueNotFormatted, $result->reason());
        self::assertSame([], $formatter->formattings);
    }

    #[Test]
    public function formatsATypedValueThroughTheFormatterOfItsMostSpecificType(
    ): void {
        $broad = FormatterSpy::bracketing(
            'broad',
            [\DateTimeInterface::class],
        );
        $narrow = FormatterSpy::bracketing(
            'narrow',
            [\DateTimeImmutable::class],
        );
        $other = FormatterSpy::bracketing('other', [Decimal::class]);

        $result = $this->formatResult($broad, $narrow, $other)(
            Result::withTypedValue(new \DateTimeImmutable('2026-01-01')),
            self::tag(),
            new Locale('uk', isLoadedByWordPress: true),
        );

        self::assertSame('[DateTimeImmutable uk]', $result->value());
        self::assertSame([], $broad->formattings);
        self::assertCount(1, $narrow->formattings);
    }

    #[Test]
    public function takesTheFirstOfFormattersOfEqualTypes(): void
    {
        $first = FormatterSpy::bracketing('first', [Decimal::class]);
        $second = FormatterSpy::bracketing('second', [Decimal::class]);

        $this->formatResult($first, $second)(
            Result::withTypedValue(new Decimal('5')),
            self::tag(),
            new Locale('uk', isLoadedByWordPress: true),
        );

        self::assertCount(1, $first->formattings);
        self::assertSame([], $second->formattings);
    }

    /**
     * @return iterable<string, array{list<class-string>}>
     */
    public static function ordersOfTypes(): iterable
    {
        $wide = \DateTimeInterface::class;
        $narrow = \DateTimeImmutable::class;

        yield 'the wide type first' => [[$wide, $narrow]];
        yield 'the narrow type first' => [[$narrow, $wide]];
    }

    /**
     * @param list<class-string> $types
     */
    #[Test]
    #[DataProvider('ordersOfTypes')]
    public function comparesTheMostSpecificTypeOfEachFormatter(
        array $types,
    ): void {
        $first = FormatterSpy::bracketing('first', $types);
        $second = FormatterSpy::bracketing(
            'second',
            [\DateTimeImmutable::class],
        );

        $this->formatResult($first, $second)(
            Result::withTypedValue(new \DateTimeImmutable('2026-01-01')),
            self::tag(),
            new Locale('uk', isLoadedByWordPress: true),
        );

        self::assertCount(1, $first->formattings);
        self::assertSame([], $second->formattings);
    }

    #[Test]
    public function givesValueNotFormattedForATypedValueThatNoFormatterTakes(
    ): void {
        $result = $this->formatResult(
            FormatterSpy::bracketing('number', [Decimal::class]),
        )(
            Result::withTypedValue(new \DateTimeImmutable('2026-01-01')),
            self::tag(),
            new Locale('uk', isLoadedByWordPress: true),
        );

        self::assertSame(Reason::ValueNotFormatted, $result->reason());
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function undescribedArguments(): iterable
    {
        yield 'argument that the description holds no parameter for' => [
            ['currency' => 'UAH'],
        ];
        yield 'value outside the choices' => [['rounding_mode' => 'half_towards_zero']];
    }

    /**
     * @param array<string, string> $arguments
     */
    #[Test]
    #[DataProvider('undescribedArguments')]
    public function refusesAnArgumentThatTheDescriptionDoesNotTake(
        array $arguments,
    ): void {
        $formatter = FormatterSpy::bracketing(
            'number',
            [Decimal::class],
            new Description('number', [
                new Parameter('decimals', 'digits'),
                new Parameter('rounding_mode', 'rounding', [
                    new Choice('half_away_from_zero', 'away from zero'),
                ]),
            ]),
        );

        $result = $this->formatResult($formatter)(
            Result::withTypedValue(new Decimal('5')),
            self::tag(null, $arguments),
            new Locale('uk', isLoadedByWordPress: true),
        );

        self::assertSame(Reason::ArgumentsInvalid, $result->reason());
        self::assertSame([], $formatter->formattings);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function throwingMethods(): iterable
    {
        yield 'types' => ['types'];
        yield 'description' => ['description'];
        yield 'format' => ['format'];
    }

    #[Test]
    #[DataProvider('throwingMethods')]
    public function givesFormatterFailedForAFormatterThatThrows(
        string $method,
    ): void {
        $throw = static fn(): never => throw new \RuntimeException('down.');
        $formatter = new FormatterSpy(
            'number',
            $method === 'types' ? $throw : static fn(): array => [],
            $method === 'description'
                ? $throw
                : static fn(): Description => new Description('number'),
            $method === 'format'
                ? $throw
                : static fn(): Result => Result::withValue('5'),
        );

        $result = $this->formatResult($formatter)(
            Result::withValue('5'),
            self::tag('number'),
            new Locale('uk', isLoadedByWordPress: true),
        );

        self::assertSame(Reason::FormatterFailed, $result->reason());
        self::assertSame(
            [[
                FormatterSpy::class . '::' . $method,
                Failure::FormatterThrew,
                ['RuntimeException', 'down.'],
            ]],
            $this->failureReports->failures,
        );
    }

    /**
     * @return iterable<string, array{array<mixed>}>
     */
    public static function wrongTypes(): iterable
    {
        yield 'no class' => [['Acme\NoSuchClass']];
        yield 'no string' => [[5]];
    }

    /**
     * @param array<mixed> $types
     */
    #[Test]
    #[DataProvider('wrongTypes')]
    public function givesFormatterFailedOnceAskedForTypesThatAreNoClasses(
        array $types,
    ): void {
        $formatter = new FormatterSpy(
            'number',
            static fn(): array => $types,
            static fn(): Description => new Description('number'),
            static fn(): Result => Result::withValue('5'),
        );
        $formatResult = $this->formatResult($formatter);

        $first = $formatResult(
            Result::withValue('5'),
            self::tag('number'),
            new Locale('uk', isLoadedByWordPress: true),
        );
        $second = $formatResult(
            Result::withValue('6'),
            self::tag('number'),
            new Locale('uk', isLoadedByWordPress: true),
        );

        self::assertSame(Reason::FormatterFailed, $first->reason());
        self::assertSame(Reason::FormatterFailed, $second->reason());
        self::assertSame(1, $formatter->typesCallCount);
        self::assertSame(
            [[
                FormatterSpy::class . '::types',
                Failure::FormatterGaveWrongTypes,
                [],
            ]],
            $this->failureReports->failures,
        );
    }

    #[Test]
    public function asksEachFormatterForItsDeclarationOnce(): void
    {
        $formatter = FormatterSpy::bracketing('number', [Decimal::class]);
        $formatResult = $this->formatResult($formatter);

        foreach (['5', '6'] as $decimal) {
            $formatResult(
                Result::withTypedValue(new Decimal($decimal)),
                self::tag(),
                new Locale('uk', isLoadedByWordPress: true),
            );
            $formatResult(
                Result::withValue($decimal),
                self::tag('number'),
                new Locale('uk', isLoadedByWordPress: true),
            );
        }

        self::assertCount(4, $formatter->formattings);
        self::assertSame(1, $formatter->typesCallCount);
        self::assertSame(1, $formatter->descriptionCallCount);
    }

    #[Test]
    public function givesFormatterFailedForATypedValueOfAFormatter(): void
    {
        $formatter = new FormatterSpy(
            'number',
            static fn(): array => [],
            static fn(): Description => new Description('number'),
            static fn(): Result => Result::withTypedValue(new Decimal('5')),
        );

        $result = $this->formatResult($formatter)(
            Result::withValue('5'),
            self::tag('number'),
            new Locale('uk', isLoadedByWordPress: true),
        );

        self::assertSame(Reason::FormatterFailed, $result->reason());
        self::assertSame(
            [[
                FormatterSpy::class . '::format',
                Failure::FormatterGaveTypedValue,
                [],
            ]],
            $this->failureReports->failures,
        );
    }

    #[Test]
    public function givesFormatterFailedForATextThatIsNoUtf8(): void
    {
        $formatter = new FormatterSpy(
            'number',
            static fn(): array => [],
            static fn(): Description => new Description('number'),
            static fn(): Result => Result::withValue("5\xA0000"),
        );

        $result = $this->formatResult($formatter)(
            Result::withValue('5000'),
            self::tag('number'),
            new Locale('uk', isLoadedByWordPress: true),
        );

        self::assertSame(Reason::FormatterFailed, $result->reason());
        self::assertSame(
            [[
                FormatterSpy::class . '::format',
                Failure::FormatterGaveNonUtf8Text,
                [],
            ]],
            $this->failureReports->failures,
        );
    }

    /**
     * @return iterable<string, array{Reason}>
     */
    public static function reservedReasons(): iterable
    {
        yield 'formatter not registered' => [Reason::FormatterNotRegistered];
        yield 'formatter failed' => [Reason::FormatterFailed];
        yield 'source not registered' => [Reason::SourceNotRegistered];
    }

    #[Test]
    #[DataProvider('reservedReasons')]
    public function givesFormatterFailedForAReasonThatNoFormatterMayGive(
        Reason $reason,
    ): void {
        $result = $this->formatResult(self::refusing($reason))(
            Result::withValue('5'),
            self::tag('number'),
            new Locale('uk', isLoadedByWordPress: true),
        );

        self::assertSame(Reason::FormatterFailed, $result->reason());
        self::assertSame(
            [[
                FormatterSpy::class . '::format',
                Failure::FormatterGaveReservedReason,
                [$reason->value],
            ]],
            $this->failureReports->failures,
        );
    }

    /**
     * @return iterable<string, array{Reason}>
     */
    public static function formatterReasons(): iterable
    {
        $reservedReasons = array_column(
            iterator_to_array(self::reservedReasons(), false),
            0,
        );

        foreach (Reason::cases() as $reason) {
            if (!in_array($reason, $reservedReasons, true)) {
                yield $reason->value => [$reason];
            }
        }
    }

    #[Test]
    #[DataProvider('formatterReasons')]
    public function keepsAReasonThatAFormatterGives(Reason $reason): void
    {
        $result = $this->formatResult(self::refusing($reason))(
            Result::withValue('5'),
            self::tag('number'),
            new Locale('uk', isLoadedByWordPress: true),
        );

        self::assertSame($reason, $result->reason());
        self::assertSame([], $this->failureReports->failures);
    }

    #[Test]
    public function givesTheFilterTheTextValueSourceArgumentsAndLocale(
    ): void {
        $number = new Decimal('5');
        $this->hooks->valueText = static fn(string $text): string
            => $text . '!';

        $result = $this->formatResult(
            FormatterSpy::bracketing('number', [Decimal::class]),
        )(
            Result::withTypedValue($number),
            self::tag(),
            new Locale('uk', isLoadedByWordPress: true),
        );

        self::assertSame('[' . Decimal::class . ' uk]!', $result->value());
        self::assertEquals(
            [[
                '[' . Decimal::class . ' uk]',
                $number,
                'acme/price',
                new ArgumentSet(['sku' => 'a1']),
                new Locale('uk', isLoadedByWordPress: true),
            ]],
            $this->hooks->valueTextArguments,
        );
    }

    #[Test]
    public function keepsTheTextWhenTheFilterGivesNoString(): void
    {
        $this->hooks->valueText = static fn(): int => 5;

        $result = $this->formatResult()(
            Result::withValue('rabbit'),
            self::tag(),
            new Locale('uk', isLoadedByWordPress: true),
        );

        self::assertSame('rabbit', $result->value());
        self::assertSame(
            [[
                FormatResult::class . '::__invoke',
                WrongUse::NonStringValueText,
                ['int'],
            ]],
            $this->wrongUseReports->wrongUses,
        );
    }

    #[Test]
    public function keepsTheTextWhenTheFilterGivesNoUtf8(): void
    {
        $this->hooks->valueText = static fn(): string => "caf\xE9";

        $result = $this->formatResult()(
            Result::withValue('rabbit'),
            self::tag(),
            new Locale('uk', isLoadedByWordPress: true),
        );

        self::assertSame('rabbit', $result->value());
        self::assertSame(
            [[
                FormatResult::class . '::__invoke',
                WrongUse::NonUtf8ValueText,
                [],
            ]],
            $this->wrongUseReports->wrongUses,
        );
    }

    #[Test]
    public function letsTheFilterEmptyTheText(): void
    {
        $this->hooks->valueText = static fn(): string => '';

        $result = $this->formatResult()(
            Result::withValue('rabbit'),
            self::tag(),
            new Locale('uk', isLoadedByWordPress: true),
        );

        self::assertSame('', $result->value());
    }

    /**
     * @return iterable<string, array{Result, \Closure(string): string, bool}>
     */
    public static function filteredResults(): iterable
    {
        $unchanged = static fn(string $text): string => $text;
        $changed = static fn(string $text): string => "the {$text}";

        yield 'localized text as the source gives it' => [
            Result::withLocalizedValue('rabbit'),
            $unchanged,
            true,
        ];
        yield 'localized text that the filter changes' => [
            Result::withLocalizedValue('rabbit'),
            $changed,
            true,
        ];
        yield 'text to translate that the filter changes' => [
            Result::withValue('rabbit'),
            $changed,
            false,
        ];
    }

    /**
     * the filter does not say which locale its text is in,
     * so the word of the source on its own text stands
     *
     * @param \Closure(string): string $filter
     */
    #[Test]
    #[DataProvider('filteredResults')]
    public function takesTheWordOfTheSourceOnAFilteredText(
        Result $given,
        \Closure $filter,
        bool $isLocalized,
    ): void {
        $this->hooks->valueText = $filter;

        $result = $this->formatResult()(
            $given,
            self::tag(),
            new Locale('uk', isLoadedByWordPress: true),
        );

        self::assertSame($isLocalized, $result->isLocalized());
    }

    /**
     * @return iterable<string, array{Result, Result, bool}>
     */
    public static function formattedResults(): iterable
    {
        yield 'a formatter that localizes a stored value' => [
            Result::withValue('5'),
            Result::withLocalizedValue('5,0'),
            true,
        ];
        yield 'a formatter that writes words to translate' => [
            Result::withLocalizedValue('5'),
            Result::withValue('5 years'),
            false,
        ];
    }

    #[Test]
    #[DataProvider('formattedResults')]
    public function takesTheWordOfAFormatterOnItsText(
        Result $given,
        Result $formatted,
        bool $isLocalized,
    ): void {
        $formatResult = $this->formatResult(new FormatterSpy(
            'number',
            static fn(): array => [],
            static fn(): Description => new Description('number'),
            static fn(): Result => $formatted,
        ));

        $result = $formatResult(
            $given,
            self::tag('number'),
            new Locale('uk', isLoadedByWordPress: true),
        );

        self::assertSame($isLocalized, $result->isLocalized());
    }

    /**
     * a formatter may give a text that it kept with its placeholders
     */
    #[Test]
    public function putsTheValuesIntoATextThatAFormatterGives(): void
    {
        $this->placeholderReplacer->values = ['placeholder' => '12'];
        $formatResult = $this->formatResult(new FormatterSpy(
            'title',
            static fn(): array => [],
            static fn(): Description => new Description('title'),
            static fn(): Result => Result::withValue('title placeholder'),
        ));

        $result = $formatResult(
            Result::withValue('rabbit'),
            self::tag('title'),
            new Locale('uk', isLoadedByWordPress: true),
        );

        self::assertSame('title 12', $result->value());
        self::assertSame(
            ['title placeholder'],
            $this->placeholderReplacer->texts,
        );
        self::assertSame(
            'title 12',
            $this->hooks->valueTextArguments[0][0] ?? null,
        );
    }

    /**
     * a callback of the filter may give a text
     * that it kept with its placeholders
     */
    #[Test]
    public function putsTheValuesIntoATextThatTheFilterGives(): void
    {
        $this->placeholderReplacer->values = ['placeholder' => '12'];
        $this->hooks->valueText = static fn(string $text): string
            => "{$text} placeholder";

        $result = $this->formatResult()(
            Result::withValue('rabbit'),
            self::tag(),
            new Locale('uk', isLoadedByWordPress: true),
        );

        self::assertSame('rabbit 12', $result->value());
        self::assertSame(
            ['rabbit placeholder'],
            $this->placeholderReplacer->texts,
        );
    }

    /**
     * the text of a source holds the values of its placeholders already:
     * a value in the form of a placeholder is never read as one
     */
    #[Test]
    public function readsNoPlaceholderInATextThatNothingChanged(): void
    {
        $this->placeholderReplacer->values = ['placeholder' => '12'];

        $result = $this->formatResult()(
            Result::withValue('rabbit placeholder'),
            self::tag(),
            new Locale('uk', isLoadedByWordPress: true),
        );

        self::assertSame('rabbit placeholder', $result->value());
        self::assertSame([], $this->placeholderReplacer->texts);
    }

    private function formatResult(Formatter ...$formatters): FormatResult
    {
        $registeredEntries = new RegisteredEntries(
            $this->lifecycle,
            $this->hooks,
            Extensions::calls(),
            $this->wrongUseReports,
            $this->failureReports,
            [],
            array_values($formatters),
        );

        return new FormatResult(
            $registeredEntries,
            new FormatterDeclarations($this->failureReports),
            $this->hooks,
            $this->wrongUseReports,
            $this->failureReports,
            $this->placeholderReplacer,
        );
    }

    /**
     * a tag of the source `acme/price` with the argument `sku=a1`
     *
     * @param array<string, string> $formatArguments
     */
    private static function tag(
        ?string $format = null,
        array $formatArguments = [],
    ): Tag {
        return new Tag(
            '((zminna source=acme/price sku=a1 /))',
            'acme/price',
            ['sku' => 'a1'],
            false,
            $format,
            $formatArguments,
        );
    }

    /**
     * a formatter `number` that gives no value for the reason
     */
    private static function refusing(Reason $reason): FormatterSpy
    {
        return new FormatterSpy(
            'number',
            static fn(): array => [],
            static fn(): Description => new Description('number'),
            static fn(): Result => Result::withoutValue($reason),
        );
    }
}
