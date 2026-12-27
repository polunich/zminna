<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application;

use Polunich\Zminna\Source\Domain\Description\Choice;
use Polunich\Zminna\Source\Domain\Description\Search;

/**
 * a source that finds the values of a parameter for a search text,
 * such as the IDs of the pets whose names hold it,
 * which an editor offers to an author who writes a tag.
 * a source implements it beside `Source`
 *
 * @api
 */
interface Searchable
{
    /**
     * at most `Search::count()` values of the parameter that the search names,
     * each with a label in the language of the request, the best first;
     * none for a parameter that the source does not search
     *
     * @return list<Choice>
     */
    public function suggestions(Search $search): array;
}
