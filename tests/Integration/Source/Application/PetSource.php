<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Application;

use Polunich\Zminna\Source\Application\Describable;
use Polunich\Zminna\Source\Application\Searchable;
use Polunich\Zminna\Source\Application\Source;
use Polunich\Zminna\Source\Domain\Description\Choice;
use Polunich\Zminna\Source\Domain\Description\Description;
use Polunich\Zminna\Source\Domain\Description\Parameter;
use Polunich\Zminna\Source\Domain\Description\ParameterSet;
use Polunich\Zminna\Source\Domain\Description\Search;
use Polunich\Zminna\Source\Domain\Lookup\ArgumentSet;
use Polunich\Zminna\Source\Domain\Lookup\Lookup;
use Polunich\Zminna\Source\Domain\Lookup\Result;

/**
 * describes itself in full, answers by the request data
 * and gives as many suggestions as the search asks for
 */
final class PetSource implements Source, Describable, Searchable
{
    public const NAME = 'petstore/pets';

    public function name(): string
    {
        return self::NAME;
    }

    /**
     * @return list<string>
     */
    public function requestDataKeys(): array
    {
        return ['status'];
    }

    /**
     * @return list<Result>
     */
    public function results(Lookup $lookup): array
    {
        $status = $lookup->requestData()['status'];

        return array_map(
            static fn(ArgumentSet $argumentSet): Result => Result::withValue(
                sprintf(
                    'pet %s is %s',
                    $argumentSet->get('id') ?? '',
                    (string) $status,
                ),
            ),
            $lookup->argumentSets(),
        );
    }

    public function description(): Description
    {
        return new Description(
            'pet',
            [
                new Parameter('id', 'pet ID'),
                new Parameter('field', 'field of the pet', [
                    new Choice('name', 'name of the pet'),
                    new Choice('price', 'price in the shop'),
                ]),
            ],
            [new ParameterSet(['id'], ['field'])],
        );
    }

    /**
     * @return list<Choice>
     */
    public function suggestions(Search $search): array
    {
        return array_map(
            static fn(int $id): Choice => new Choice(
                (string) $id,
                $search->text() . ' ' . $id,
            ),
            range(1, $search->count()),
        );
    }
}
