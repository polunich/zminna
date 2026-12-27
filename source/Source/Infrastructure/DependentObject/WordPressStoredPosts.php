<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Infrastructure\DependentObject;

use Polunich\Zminna\Source\Application\DependentObject\StoredPosts;
use Polunich\Zminna\Source\Domain\Object\PostChange;
use Polunich\Zminna\Source\Infrastructure\Object\Database;

/**
 * reads a post through SQL:
 * every function of WordPress that gives a post may take it from the cache,
 * which an import may leave as it was before
 *
 * @internal
 */
final readonly class WordPressStoredPosts implements StoredPosts
{
    /**
     * the fields have the types that `get_post()` gives them.
     * the query reads their columns alone:
     * the text of a post is large, and no change compares it
     */
    public function fields(int $id): ?array
    {
        $database = Database::current();
        $columns = array_fill(0, count(PostChange::FIELDS), '%i');
        $row = $database->rows(
            'SELECT ' . implode(', ', $columns) . ' FROM %i WHERE ID = %d',
            [...PostChange::FIELDS, $database->table('posts'), $id],
        )[0] ?? null;

        if ($row === null) {
            return null;
        }

        $fields = [];

        foreach (PostChange::FIELDS as $name) {
            $fields[$name] = sanitize_post_field(
                $name,
                $row->{$name},
                $id,
                'raw',
            );
        }

        return $fields;
    }
}
