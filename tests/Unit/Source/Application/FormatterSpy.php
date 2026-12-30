<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Source\Application;

use Polunich\Zminna\Source\Application\Formatter;
use Polunich\Zminna\Source\Domain\Description\Description;
use Polunich\Zminna\Source\Domain\Formatting\Formatting;
use Polunich\Zminna\Source\Domain\Lookup\Result;

/**
 * answers with what its closures return, and records what it is asked
 */
final class FormatterSpy implements Formatter
{
    /**
     * @var list<Formatting>
     */
    public array $formattings = [];

    public int $typesCallCount = 0;

    public int $descriptionCallCount = 0;

    /**
     * what runs when the formatter is asked for its name
     *
     * @var (\Closure(): void)|null
     */
    public ?\Closure $nameListener = null;

    /**
     * @param \Closure(): array<mixed> $types
     * @param \Closure(): Description $description
     * @param \Closure(Formatting): Result $format
     */
    public function __construct(
        private readonly string $name,
        private readonly \Closure $types,
        private readonly \Closure $description,
        private readonly \Closure $format,
    ) {}

    /**
     * a formatter of the types that gives the value
     * with its arguments and locale in brackets, such as `[5 decimals=2 uk]`;
     * a typed value stands there as the name of its type
     *
     * @param list<class-string> $types
     */
    public static function bracketing(
        string $name,
        array $types = [],
        Description $description = new Description('bracketing'),
    ): self {
        return new self(
            $name,
            static fn(): array => $types,
            static fn(): Description => $description,
            static fn(Formatting $formatting): Result
                => Result::withValue(self::text($formatting)),
        );
    }

    public static function text(Formatting $formatting): string
    {
        $value = $formatting->value();
        $parts = [is_string($value) ? $value : get_debug_type($value)];

        foreach ($formatting->arguments() as $name => $argument) {
            $parts[] = $name . '=' . $argument;
        }

        $parts[] = $formatting->pageLocale()->locale()->identifier();

        return '[' . implode(' ', $parts) . ']';
    }

    public function name(): string
    {
        if ($this->nameListener !== null) {
            ($this->nameListener)();
        }

        return $this->name;
    }

    /**
     * @return list<class-string>
     */
    public function types(): array
    {
        $this->typesCallCount++;

        // @phpstan-ignore return.type (the tests break the contract on purpose)
        return ($this->types)();
    }

    public function description(): Description
    {
        $this->descriptionCallCount++;

        return ($this->description)();
    }

    public function format(Formatting $formatting): Result
    {
        $this->formattings[] = $formatting;

        return ($this->format)($formatting);
    }
}
