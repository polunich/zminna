<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Source\Application;

use Polunich\Zminna\Source\Application\Source;
use Polunich\Zminna\Source\Domain\Lookup\ArgumentSet;
use Polunich\Zminna\Source\Domain\Lookup\Lookup;
use Polunich\Zminna\Source\Domain\Lookup\Result;

/**
 * answers with what its closures return, and records the lookups it gets
 */
final class SourceSpy implements Source
{
    /**
     * @var list<Lookup>
     */
    public array $lookups = [];

    public int $requestDataKeysCallCount = 0;

    /**
     * what runs when the source is asked for its name
     *
     * @var (\Closure(): void)|null
     */
    public ?\Closure $nameListener = null;

    /**
     * @param \Closure(): mixed $keys
     * @param \Closure(Lookup): mixed $results
     */
    public function __construct(
        private readonly string $name,
        private readonly \Closure $keys,
        private readonly \Closure $results,
    ) {}

    /**
     * a source that gives each argument set its own text as the value
     *
     * @param list<string> $keys
     */
    public static function echoing(string $name, array $keys = []): self
    {
        return new self(
            $name,
            static fn(): array => $keys,
            static fn(Lookup $lookup): array => array_map(
                static fn(ArgumentSet $argumentSet): Result
                    => Result::withValue(self::text($argumentSet->toArray())),
                $lookup->argumentSets(),
            ),
        );
    }

    /**
     * the arguments as `name=value`, separated by spaces
     *
     * @param array<string, string> $arguments
     */
    public static function text(array $arguments): string
    {
        return implode(' ', array_map(
            static fn(string $name, string $value): string
                => "{$name}={$value}",
            array_keys($arguments),
            $arguments,
        ));
    }

    public function name(): string
    {
        if ($this->nameListener !== null) {
            ($this->nameListener)();
        }

        return $this->name;
    }

    /**
     * @return list<string>
     */
    public function requestDataKeys(): array
    {
        $this->requestDataKeysCallCount++;

        // @phpstan-ignore return.type (the tests break the contract on purpose)
        return ($this->keys)();
    }

    /**
     * @return list<Result>
     */
    public function results(Lookup $lookup): array
    {
        $this->lookups[] = $lookup;

        // @phpstan-ignore return.type (the tests break the contract on purpose)
        return ($this->results)($lookup);
    }

    /**
     * the arguments of each lookup the source got
     *
     * @return list<list<array<string, string>>>
     */
    public function askedArguments(): array
    {
        return array_map(
            static fn(Lookup $lookup): array => array_map(
                static fn(ArgumentSet $argumentSet): array
                    => $argumentSet->toArray(),
                $lookup->argumentSets(),
            ),
            $this->lookups,
        );
    }
}
