<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Application;

use Polunich\Zminna\Source\Application\Formatter;
use Polunich\Zminna\Source\Domain\Description\Description;
use Polunich\Zminna\Source\Domain\Formatting\Formatting;
use Polunich\Zminna\Source\Domain\Lookup\Result;

/**
 * a formatter of texts.
 * in each answer it shows a text through its closure,
 * as a formatter that renders the title of a post does,
 * and records the text by the method that was called
 */
final class FormatterSpy implements Formatter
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
     * @return list<class-string>
     */
    public function types(): array
    {
        $this->shown[__FUNCTION__][] = ($this->show)();

        return [];
    }

    public function description(): Description
    {
        $this->shown[__FUNCTION__][] = ($this->show)();

        return new Description('spy');
    }

    public function format(Formatting $formatting): Result
    {
        $this->shown[__FUNCTION__][] = ($this->show)();

        return Result::withValue('f');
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
}
