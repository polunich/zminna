<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Application;

use Polunich\Zminna\Source\Application\Source;
use Polunich\Zminna\Source\Domain\Lookup\ArgumentSet;
use Polunich\Zminna\Source\Domain\Lookup\Lookup;
use Polunich\Zminna\Source\Domain\Lookup\Result;

/**
 * gives, for the argument `id`, the text that its closure shows for it,
 * as a source that shows the title of a post does
 */
final class ShowingSource implements Source
{
    public const NAME = 'zminna-test/shown';

    /**
     * @param \Closure(int): string $shown
     */
    public function __construct(private readonly \Closure $shown) {}

    public function name(): string
    {
        return self::NAME;
    }

    /**
     * @return list<string>
     */
    public function requestDataKeys(): array
    {
        return [];
    }

    /**
     * @return list<Result>
     */
    public function results(Lookup $lookup): array
    {
        return array_map(
            fn(ArgumentSet $argumentSet): Result => Result::withValue(
                ($this->shown)((int) $argumentSet->get('id')),
            ),
            $lookup->argumentSets(),
        );
    }

    /**
     * the self-closing tag of the ID
     */
    public static function tag(int $id): string
    {
        return '((zminna source=' . self::NAME . ' id=' . $id . ' /))';
    }

    /**
     * the tag of the ID with the fallback
     */
    public static function withFallback(int $id, string $fallback): string
    {
        return '((zminna source=' . self::NAME . ' id=' . $id . '))'
            . $fallback . '((/zminna))';
    }
}
