<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Source\Application\Registry;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Source\Application\Formatter;
use Polunich\Zminna\Source\Application\Registry\IsolatedFormatter;
use Polunich\Zminna\Source\Domain\Description\Description;
use Polunich\Zminna\Source\Domain\Formatting\Formatting;
use Polunich\Zminna\Source\Domain\Lookup\Result;
use Polunich\Zminna\Tests\Extensions;
use Polunich\Zminna\Tests\Unit\Shared\Application\ExtensionCallStack;
use Polunich\Zminna\Tests\Unit\Source\Application\FormatterSpy;

final class IsolatedFormatterTest extends TestCase
{
    #[Test]
    public function givesTheNameTheTypesAndTheDescriptionOfTheFormatter(
    ): void {
        $description = new Description('price');
        $isolated = new IsolatedFormatter(
            FormatterSpy::bracketing(
                'acme/price',
                [\Stringable::class],
                $description,
            ),
            Extensions::calls(),
        );

        self::assertSame('acme/price', $isolated->name());
        self::assertSame([\Stringable::class], $isolated->types());
        self::assertSame($description, $isolated->description());
    }

    #[Test]
    public function givesWhatTheFormatterMakesOfTheFormatting(): void
    {
        $result = Result::withValue('5.00');
        $formatter = new FormatterSpy(
            'acme/price',
            static fn(): array => [],
            static fn(): Description => new Description('price'),
            static fn(): Result => $result,
        );
        $formatting = new Formatting('5', ['decimals' => '2']);

        $given = (new IsolatedFormatter($formatter, Extensions::calls()))
            ->format($formatting);

        self::assertSame($result, $given);
        self::assertSame([$formatting], $formatter->formattings);
    }

    #[Test]
    public function namesTheFormatterByItsType(): void
    {
        $isolated = new IsolatedFormatter(
            FormatterSpy::bracketing('acme/price'),
            Extensions::calls(),
        );

        self::assertSame(FormatterSpy::class, $isolated->type());
    }

    /**
     * each call to a formatter
     *
     * @return iterable<string, array{\Closure(IsolatedFormatter): mixed}>
     */
    public static function calls(): iterable
    {
        yield 'name' => [
            static fn(IsolatedFormatter $formatter): string
                => $formatter->name(),
        ];
        yield 'types' => [
            static fn(IsolatedFormatter $formatter): array
                => $formatter->types(),
        ];
        yield 'description' => [
            static fn(IsolatedFormatter $formatter): Description
                => $formatter->description(),
        ];
        yield 'format' => [
            static fn(IsolatedFormatter $formatter): Result
                => $formatter->format(new Formatting('5')),
        ];
    }

    /**
     * @param \Closure(IsolatedFormatter): mixed $call
     */
    #[Test]
    #[DataProvider('calls')]
    public function throwsWhatTheFormatterThrows(\Closure $call): void
    {
        $thrown = new \RuntimeException('no database.');
        $isolated = new IsolatedFormatter(
            self::formatterThatRuns(
                static fn() => throw $thrown,
            ),
            Extensions::calls(),
        );

        try {
            $call($isolated);
            self::fail('the call threw nothing.');
        } catch (\RuntimeException $caught) {
            self::assertSame($thrown, $caught);
        }
    }

    /**
     * the call stack tells the code that reads it
     * that a text made meanwhile goes into an answer of the formatter
     *
     * @param \Closure(IsolatedFormatter): mixed $call
     */
    #[Test]
    #[DataProvider('calls')]
    public function asksTheFormatterInACallThatTheCallStackShows(
        \Closure $call,
    ): void {
        $shown = [];
        $isolated = new IsolatedFormatter(
            self::formatterThatRuns(
                static function () use (&$shown): void {
                    $shown[] = ExtensionCallStack::showsACall();
                },
            ),
            Extensions::calls(),
        );

        $call($isolated);

        self::assertSame([true], $shown);
    }

    /**
     * a formatter that runs the closure whenever it is asked
     *
     * @param \Closure(): void $whenAsked
     */
    private static function formatterThatRuns(\Closure $whenAsked): Formatter
    {
        return new class ($whenAsked) implements Formatter {
            /**
             * @param \Closure(): void $whenAsked
             */
            public function __construct(
                private readonly \Closure $whenAsked,
            ) {}

            public function name(): string
            {
                ($this->whenAsked)();

                return 'acme/price';
            }

            public function types(): array
            {
                ($this->whenAsked)();

                return [];
            }

            public function description(): Description
            {
                ($this->whenAsked)();

                return new Description('price');
            }

            public function format(Formatting $formatting): Result
            {
                ($this->whenAsked)();

                return Result::withValue('');
            }
        };
    }
}
