<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Infrastructure\ObjectChange;

use Polunich\Zminna\Source\Application\ObjectChange\TermIds;
use Polunich\Zminna\Source\Infrastructure\Object\Database;
use Polunich\Zminna\Source\Infrastructure\Object\IdQuery;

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
        $placeholders = IdQuery::placeholders($termTaxonomyIds);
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
