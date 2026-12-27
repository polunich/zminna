<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Source\Application;

use Polunich\Zminna\Source\Application\Describable;
use Polunich\Zminna\Source\Application\Searchable;
use Polunich\Zminna\Source\Application\Source;
use Polunich\Zminna\Source\Domain\Description\Choice;
use Polunich\Zminna\Source\Domain\Description\Description;
use Polunich\Zminna\Source\Domain\Description\Search;
use Polunich\Zminna\Source\Domain\Lookup\Lookup;

/**
 * describes itself and searches through the closures that a test gives,
 * and records each search
 */
final class SearchableSourceSpy implements Source, Describable, Searchable
{
    /**
     * @var list<Search>
     */
    public array $searches = [];

    /**
     * @param \Closure(): Description $description
     * @param \Closure(Search): array<mixed> $suggestions
     */
    public function __construct(
        private readonly string $name,
        private readonly \Closure $description,
        private readonly \Closure $suggestions,
    ) {}

    public function name(): string
    {
        return $this->name;
    }

    public function requestDataKeys(): array
    {
        return ['currency'];
    }

    public function results(Lookup $lookup): array
    {
        return [];
    }

    public function description(): Description
    {
        return ($this->description)();
    }

    /**
     * @return list<Choice>
     */
    public function suggestions(Search $search): array
    {
        $this->searches[] = $search;

        // @phpstan-ignore return.type (the tests break the contract on purpose)
        return ($this->suggestions)($search);
    }
}
