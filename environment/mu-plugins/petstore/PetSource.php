<?php

declare(strict_types=1);

use Polunich\Zminna\Source\Application\Describable;
use Polunich\Zminna\Source\Application\Searchable;
use Polunich\Zminna\Source\Application\Source;
use Polunich\Zminna\Source\Domain\Description\Choice;
use Polunich\Zminna\Source\Domain\Description\Description;
use Polunich\Zminna\Source\Domain\Description\Parameter;
use Polunich\Zminna\Source\Domain\Description\ParameterSet;
use Polunich\Zminna\Source\Domain\Description\Search;
use Polunich\Zminna\Source\Domain\Lookup\Lookup;
use Polunich\Zminna\Source\Domain\Lookup\Reason;
use Polunich\Zminna\Source\Domain\Lookup\Result;

/**
 * the source `petstore/pet`, the example of the README:
 * the arguments `id` and `field` give the name, the status or the category
 * of a pet of the Petstore at the base URL.
 * it describes its parameters,
 * and finds the IDs of the available pets by a part of their names
 */
final class PetSource implements Source, Describable, Searchable
{
    private const FIELDS = ['name', 'status', 'category'];

    public function __construct(private string $baseUrl) {}

    public function name(): string
    {
        return 'petstore/pet';
    }

    public function requestDataKeys(): array
    {
        return [];
    }

    public function results(Lookup $lookup): array
    {
        $pets = [];
        $results = [];

        foreach ($lookup->argumentSets() as $argumentSet) {
            $arguments = $argumentSet->toArray();
            $id = $arguments['id'] ?? '';
            $field = $arguments['field'] ?? '';

            if (
                count($arguments) !== 2
                || !ctype_digit($id)
                || !in_array($field, self::FIELDS, true)
            ) {
                $results[] = Result::withoutValue(Reason::ArgumentsInvalid);
                continue;
            }

            // one request for each pet, however many tags name it
            if (!array_key_exists($id, $pets)) {
                $pets[$id] = $this->pet($id);
            }

            $pet = $pets[$id];

            if ($pet === null) {
                $results[] = Result::withoutValue(Reason::ObjectNotFound);
                continue;
            }

            $value = $pet[$field] ?? null;

            if ($field === 'category') {
                $value = is_array($value) ? $value['name'] ?? null : null;
            }

            $results[] = is_string($value)
                ? Result::withValue($value)
                : Result::withoutValue(Reason::ValueNotFound);
        }

        return $results;
    }

    public function description(): Description
    {
        return new Description(
            __('pet', 'petstore'),
            [
                new Parameter('id', __('pet', 'petstore')),
                new Parameter('field', __('field', 'petstore'), [
                    new Choice('name', __('name', 'petstore')),
                    new Choice('status', __('status', 'petstore')),
                    new Choice('category', __('category', 'petstore')),
                ]),
            ],
            [new ParameterSet(['id', 'field'])],
        );
    }

    public function suggestions(Search $search): array
    {
        if ($search->parameter() !== 'id') {
            return [];
        }

        $choices = [];

        foreach ($this->availablePets() as $pet) {
            $id = $pet['id'] ?? null;
            $name = $pet['name'] ?? null;

            if (
                is_int($id)
                && $id >= 0
                && is_string($name)
                && stripos($name, $search->text()) !== false
            ) {
                $choices[] = new Choice((string) $id, $name);
            }
        }

        return array_slice($choices, 0, $search->count());
    }

    /**
     * the pet as the Petstore gives it, or null when it has no pet of the id
     *
     * @return array<mixed>|null
     */
    private function pet(string $id): ?array
    {
        $response = wp_remote_get(
            "{$this->baseUrl}/pet/{$id}",
            ['headers' => ['Accept' => 'application/json']],
        );

        if (is_wp_error($response)) {
            throw new RuntimeException($response->get_error_message());
        }

        $code = wp_remote_retrieve_response_code($response);

        if ($code === 404) {
            return null;
        }

        $pet = json_decode(wp_remote_retrieve_body($response), true);

        if ($code !== 200 || !is_array($pet)) {
            throw new RuntimeException(sprintf(
                'the Petstore must give a pet in JSON with the status 200; the status was %d.',
                $code,
            ));
        }

        return $pet;
    }

    /**
     * the pets of the status `available`, as the Petstore gives them
     *
     * @return list<array<mixed>>
     */
    private function availablePets(): array
    {
        $response = wp_remote_get(
            "{$this->baseUrl}/pet/findByStatus?status=available",
            ['headers' => ['Accept' => 'application/json']],
        );

        if (is_wp_error($response)) {
            throw new RuntimeException($response->get_error_message());
        }

        $code = wp_remote_retrieve_response_code($response);
        $pets = json_decode(wp_remote_retrieve_body($response), true);

        if ($code !== 200 || !is_array($pets)) {
            throw new RuntimeException(sprintf(
                'the Petstore must give a list in JSON with the status 200; the status was %d.',
                $code,
            ));
        }

        return array_values(array_filter($pets, is_array(...)));
    }
}
