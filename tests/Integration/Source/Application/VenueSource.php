<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Application;

use Polunich\Zminna\Source\Application\Searchable;
use Polunich\Zminna\Source\Application\Source;
use Polunich\Zminna\Source\Domain\Description\Choice;
use Polunich\Zminna\Source\Domain\Description\Search;
use Polunich\Zminna\Source\Domain\Lookup\Lookup;
use Polunich\Zminna\Source\Domain\Lookup\Reason;
use Polunich\Zminna\Source\Domain\Lookup\Result;

/**
 * finds a venue by a part of its name, and gives no value
 */
final class VenueSource implements Source, Searchable
{
    public const NAME = 'acme/venues';

    private const VENUES = [
        7 => 'Dubai Opera',
        8 => 'Coca-Cola Arena',
    ];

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
            static fn(): Result => Result::withoutValue(
                Reason::ValueNotFound,
            ),
            $lookup->argumentSets(),
        );
    }

    /**
     * @return list<Choice>
     */
    public function suggestions(Search $search): array
    {
        $suggestions = [];

        foreach (self::VENUES as $id => $name) {
            if (stripos($name, $search->text()) !== false) {
                $suggestions[] = new Choice((string) $id, $name);
            }
        }

        return $suggestions;
    }
}
