<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Infrastructure\Object;

use Polunich\Zminna\Source\Application\ObjectChange\ObjectReadException;

/**
 * a query for the IDs of posts or comments, which reads the database each time.
 * it is SQL, since WordPress may give posts another parent or author
 * through SQL without dropping the results of the queries that it remembers,
 * and a plugin may narrow every query of `WP_Query` and `WP_Comment_Query`.
 * a post or an author may have any number of them,
 * so the query reads page after page, each when its first ID is asked for
 *
 * @internal
 */
final class IdQuery
{
    /**
     * the most rows that a page reads into memory, about 6 MB of them.
     * each page looks for its start in the table again,
     * so that smaller pages take many times as long as one query for all,
     * and pages of this size about twice as long at most
     */
    private const PAGE_SIZE = 10_000;

    /**
     * the IDs of the posts that meet the condition, in ascending order,
     * whatever their type and status
     *
     * @param literal-string $condition SQL with the placeholders of `wpdb`
     * @param list<int|string> $values those of the placeholders
     *
     * @return \Generator<int>
     *
     * @throws ObjectReadException as an ID is asked for
     */
    public static function ofPosts(string $condition, array $values): \Generator
    {
        return self::ids('posts', 'ID', $condition, $values);
    }

    /**
     * the IDs of the comments that meet the condition, in ascending order
     *
     * @param literal-string $condition SQL with the placeholders of `wpdb`
     * @param list<int|string> $values those of the placeholders
     *
     * @return \Generator<int>
     *
     * @throws ObjectReadException as an ID is asked for
     */
    public static function ofComments(
        string $condition,
        array $values,
    ): \Generator {
        return self::ids('comments', 'comment_ID', $condition, $values);
    }

    /**
     * the placeholders of `wpdb` for the values of an `IN`
     *
     * @param non-empty-list<int>|non-empty-list<string> $values
     *
     * @return literal-string
     */
    public static function placeholders(array $values): string
    {
        return implode(', ', array_fill(
            0,
            count($values),
            is_int($values[0]) ? '%d' : '%s',
        ));
    }

    /**
     * each page starts after the last ID of the one before it,
     * so that a row that comes or goes meanwhile moves no other one
     * from a page to the next
     *
     * @param 'posts'|'comments' $table the property of `wpdb`
     *        that names the table
     * @param literal-string $condition
     * @param list<int|string> $values
     *
     * @return \Generator<int>
     *
     * @throws ObjectReadException
     */
    private static function ids(
        string $table,
        string $idColumn,
        string $condition,
        array $values,
    ): \Generator {
        $database = Database::current();
        $lastId = 0;

        do {
            $ids = wp_parse_id_list(array_column($database->rows(
                "SELECT %i FROM %i WHERE ({$condition}) AND %i > %d"
                    . ' ORDER BY %i LIMIT %d',
                [
                    $idColumn,
                    $database->table($table),
                    ...$values,
                    $idColumn,
                    $lastId,
                    $idColumn,
                    self::PAGE_SIZE,
                ],
            ), $idColumn));

            foreach ($ids as $id) {
                $lastId = $id;

                yield $id;
            }
        } while (count($ids) === self::PAGE_SIZE);
    }
}
