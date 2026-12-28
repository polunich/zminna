<?php

declare(strict_types=1);

namespace Polunich\Zminna\Shared\Infrastructure;

use Polunich\Zminna\Shared\Application\ObjectReadException;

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
     * @param 'posts'|'postmeta'|'comments'|'term_taxonomy' $property
     *        that of `wpdb` that names the table
     */
    public function table(string $property): string
    {
        return $this->wpdb->{$property};
    }

    /**
     * the placeholders of `wpdb` for the values of an `IN`.
     * a number goes there as a number: MySQL documents its comparison
     * with a text as one of floating-point numbers,
     * which do not hold every ID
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
            // `wpdb` gives no message for a connection that it lost
            $message = $this->wpdb->last_error !== ''
                ? $this->wpdb->last_error
                : 'the database did not run the query.';

            // the message is plain text, escaped where it goes into HTML
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new ObjectReadException($message);
        }

        return array_values($this->wpdb->last_result ?? []);
    }

    /**
     * what a function returns that reads the database by IDs
     * through WordPress or a plugin, by any number of queries.
     * a read by a text goes through `rows()`: `wpdb` may refuse the text
     * for its characters, and records no error then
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
        $errorCount = count(self::recordedErrors());
        $result = $function();
        $errors = array_slice(self::recordedErrors(), $errorCount);

        if ($errors !== []) {
            // the message is plain text, escaped where it goes into HTML
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new ObjectReadException($errors[0]);
        }

        return $result;
    }

    /**
     * the messages of the queries that failed in the request,
     * which `wpdb` records whether or not it shows them
     *
     * @return list<string>
     */
    private static function recordedErrors(): array
    {
        $errors = $GLOBALS['EZSQL_ERROR'] ?? [];

        return array_values(array_filter(
            array_column(is_array($errors) ? $errors : [], 'error_str'),
            is_string(...),
        ));
    }
}
