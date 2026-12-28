<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Infrastructure\SuspendedInvalidation;

use Polunich\Zminna\Shared\Infrastructure\Database;
use Polunich\Zminna\Source\Application\SuspendedInvalidation\TermIds;

/**
 * finds the terms through one query, however many IDs it gets:
 * WordPress names all the children of a deleted term at once
 *
 * @internal
 */
final readonly class WordPressTermIds implements TermIds
{
    public function ofTermTaxonomies(array $termTaxonomyIds): array
    {
        if ($termTaxonomyIds === []) {
            return [];
        }

        $database = Database::current();
        $placeholders = Database::placeholders($termTaxonomyIds);
        $rows = $database->rows(
            'SELECT term_id FROM %i'
                . " WHERE term_taxonomy_id IN ({$placeholders})",
            [$database->table('term_taxonomy'), ...$termTaxonomyIds],
        );

        return array_values(
            wp_parse_id_list(array_column($rows, 'term_id')),
        );
    }
}
