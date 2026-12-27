<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Application;

use Polunich\Zminna\Source\Application\Describable;
use Polunich\Zminna\Source\Application\Searchable;
use Polunich\Zminna\Source\Application\Source;
use Polunich\Zminna\Source\Domain\Description\Choice;
use Polunich\Zminna\Source\Domain\Description\Description;
use Polunich\Zminna\Source\Domain\Description\Search;
use Polunich\Zminna\Source\Domain\Lookup\ArgumentSet;
use Polunich\Zminna\Source\Domain\Lookup\Lookup;
use Polunich\Zminna\Source\Domain\Lookup\Result;

/**
 * a source that describes itself and searches.
 * in each answer it shows a text through its closure,
 * as a source that renders the title of a post does,
 * and records the text by the method that was called
 */
final class SourceSpy implements Source, Describable, Searchable
{
    public const NAME = 'zminna-test/spy';

    /**
     * the texts that the closure showed, by the method
     *
     * @var array<string, list<string>>
     */
    private array $shown = [];

    /**
     * @param \Closure(): string $show
     */
    public function __construct(private readonly \Closure $show) {}

    public function name(): string
    {
        $this->shown[__FUNCTION__][] = ($this->show)();

        return self::NAME;
    }

    /**
     * @return list<string>
     */
    public function requestDataKeys(): array
    {
        $this->shown[__FUNCTION__][] = ($this->show)();

        return [];
    }

    /**
     * @return list<Result>
     */
    public function results(Lookup $lookup): array
    {
        $this->shown[__FUNCTION__][] = ($this->show)();

        return array_map(
            static fn(ArgumentSet $argumentSet): Result
                => Result::withValue('s'),
            $lookup->argumentSets(),
        );
    }

    public function description(): Description
    {
        $this->shown[__FUNCTION__][] = ($this->show)();

        return new Description('spy');
    }

    /**
     * @return list<Choice>
     */
    public function suggestions(Search $search): array
    {
        $this->shown[__FUNCTION__][] = ($this->show)();

        return [];
    }

    /**
     * the distinct texts that the closure showed,
     * by the method that was called, in the order of the methods' names
     *
     * @return array<string, list<string>>
     */
    public function distinctTexts(): array
    {
        $distinct = array_map(
            static fn(array $texts): array
                => array_values(array_unique($texts)),
            $this->shown,
        );
        ksort($distinct);

        return $distinct;
    }

    /**
     * the self-closing tag of the source
     */
    public static function tag(): string
    {
        return '((zminna source=' . self::NAME . ' /))';
    }
}
