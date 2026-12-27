<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Infrastructure\Object;

use Polunich\Zminna\Source\Application\ObjectChange\ObjectReadException;

/**
 * the database of WordPress,
 * which tells a read that failed from one that finds nothing.
 * of the methods of `wpdb` that read, `query()` alone does so:
 * those that return rows give none for both
 *
 * @internal
 */
final readonly class Database
{
    private function __construct(private \wpdb $wpdb) {}

    /**
     * @throws ObjectReadException where WordPress has no database
     */
    public static function current(): self
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;

        return $wpdb instanceof \wpdb
            ? new self($wpdb)
            : throw new ObjectReadException('WordPress has no `wpdb`.');
    }

    /**
     * the name of the table of the current site
     *
     * @param 'posts'|'comments'|'term_taxonomy' $property that of `wpdb`
     *        that names the table
     */
    public function table(string $property): string
    {
        return $this->wpdb->{$property};
    }

    /**
     * @param literal-string $sql with the placeholders of `wpdb`
     * @param list<int|string> $values those of the placeholders
     *
     * @return list<\stdClass>
     *
     * @throws ObjectReadException
     */
    public function rows(string $sql, array $values): array
    {
        $rowCount = $this->wpdb->query(
            // a `literal-string` holds no value from outside:
            // each one goes through a placeholder
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            (string) $this->wpdb->prepare($sql, $values),
        );

        if ($rowCount === false) {
            throw $this->failure();
        }

        return array_values($this->wpdb->last_result ?? []);
    }

    /**
     * what a function of WordPress returns that reads the database itself.
     * the error of `wpdb` is the one of its last query:
     * where the function makes none, as where a plugin answers in its place,
     * the error is that of an earlier read
     *
     * @template T
     *
     * @param \Closure(): T $function
     *
     * @return T
     *
     * @throws ObjectReadException
     */
    public function resultOf(\Closure $function): mixed
    {
        $queryCount = $this->wpdb->num_queries;
        $result = $function();

        if (
            $this->wpdb->num_queries > $queryCount
            && $this->wpdb->last_error !== ''
        ) {
            throw $this->failure();
        }

        return $result;
    }

    /**
     * `wpdb` gives no message for a connection that it lost
     */
    private function failure(): ObjectReadException
    {
        return new ObjectReadException(
            $this->wpdb->last_error !== ''
                ? $this->wpdb->last_error
                : 'the database did not run the query.',
        );
    }
}
