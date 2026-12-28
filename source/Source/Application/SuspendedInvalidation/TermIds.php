<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application\SuspendedInvalidation;

use Polunich\Zminna\Shared\Application\ObjectReadException;

/**
 * the IDs of the terms,
 * by the IDs that WordPress gives a term in its taxonomy
 *
 * @internal
 */
interface TermIds
{
    /**
     * the IDs of the terms that have one of the IDs in their taxonomy,
     * each once
     *
     * @param list<int> $termTaxonomyIds
     *
     * @return list<int>
     *
     * @throws ObjectReadException
     */
    public function ofTermTaxonomies(array $termTaxonomyIds): array;
}
