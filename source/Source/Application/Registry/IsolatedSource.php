<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application\Registry;

use Polunich\Zminna\Shared\Application\ExtensionCalls;
use Polunich\Zminna\Source\Application\Describable;
use Polunich\Zminna\Source\Application\Searchable;
use Polunich\Zminna\Source\Application\Source;
use Polunich\Zminna\Source\Domain\Description\Choice;
use Polunich\Zminna\Source\Domain\Description\Description;
use Polunich\Zminna\Source\Domain\Description\Search;
use Polunich\Zminna\Source\Domain\Lookup\Lookup;
use Polunich\Zminna\Source\Domain\Lookup\Result;

/**
 * a source that gives each answer through `ExtensionCalls`.
 * it gives what the source gives and throws what the source throws
 *
 * @internal
 */
final readonly class IsolatedSource implements Named
{
    public function __construct(
        private Source $source,
        private ExtensionCalls $extensionCalls,
    ) {}

    public function type(): string
    {
        return get_debug_type($this->source);
    }

    public function name(): string
    {
        return $this->extensionCalls->make($this->source->name(...));
    }

    /**
     * @return list<string>
     */
    public function requestDataKeys(): array
    {
        return $this->extensionCalls->make($this->source->requestDataKeys(...));
    }

    /**
     * @return list<Result>
     */
    public function results(Lookup $lookup): array
    {
        return $this->extensionCalls->make(
            fn(): array => $this->source->results($lookup),
        );
    }

    /**
     * how the source describes itself,
     * or null for a source that does not (`Describable`)
     */
    public function description(): ?Description
    {
        $source = $this->source;

        return $source instanceof Describable
            ? $this->extensionCalls->make($source->description(...))
            : null;
    }

    /**
     * whether the source finds the values of a parameter (`Searchable`)
     */
    public function isSearchable(): bool
    {
        return $this->source instanceof Searchable;
    }

    /**
     * what the source suggests for the search,
     * or null for a source that does not search
     *
     * @return list<Choice>|null
     */
    public function suggestions(Search $search): ?array
    {
        $source = $this->source;

        if (!$source instanceof Searchable) {
            return null;
        }

        return $this->extensionCalls->make(
            static fn(): array => $source->suggestions($search),
        );
    }
}
