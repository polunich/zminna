<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Shared\Infrastructure;

use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Shared\Application\ObjectReadException;
use Polunich\Zminna\Shared\Infrastructure\Database;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

final class DatabaseTest extends WordPressTestCase
{
    #[Test]
    public function tellsAReadThatFailedFromOneThatFindsNothing(): void
    {
        $read = static fn(): array => Database::current()->rows(
            'SELECT ID FROM %i WHERE ID = %d',
            [self::database()->posts, PHP_INT_MAX],
        );
        self::assertSame([], $read());

        $this->expectException(ObjectReadException::class);
        $this->expectExceptionMessage('zminna_missing_table');

        self::withBrokenQueries('SELECT ID FROM', $read);
    }

    /**
     * `wpdb` runs no query over a connection that it lost,
     * nor one that a filter empties, and gives no message for either
     */
    #[Test]
    public function tellsAReadThatTheDatabaseDidNotRun(): void
    {
        add_filter('query', static fn(): string => '');

        $this->expectException(ObjectReadException::class);
        $this->expectExceptionMessage('the database did not run the query.');

        Database::current()->rows('SELECT %d', [1]);
    }

    #[Test]
    public function tellsThatWordPressHasNoDatabase(): void
    {
        $wpdb = self::database();
        $GLOBALS['wpdb'] = null;

        $this->expectException(ObjectReadException::class);

        try {
            Database::current();
        } finally {
            $GLOBALS['wpdb'] = $wpdb;
        }
    }

    #[Test]
    public function tellsThatAFunctionOfWordPressFailedToRead(): void
    {
        $id = self::factory()->post->create();
        clean_post_cache($id);

        $this->expectException(ObjectReadException::class);
        $this->expectExceptionMessage('zminna_missing_table');

        self::withBrokenQueries(
            "WHERE ID = {$id}",
            static fn() => Database::current()
                ->resultOf(static fn() => get_post($id)),
        );
    }

    /**
     * `wpdb` declares the list of the failed queries with the first of them
     */
    #[Test]
    public function givesTheResultOfAFunctionWhereNoQueryHasFailedYet(): void
    {
        $errors = $GLOBALS['EZSQL_ERROR'] ?? [];
        unset($GLOBALS['EZSQL_ERROR']);

        try {
            $result = Database::current()->resultOf(static fn(): int => 5);
        } finally {
            $GLOBALS['EZSQL_ERROR'] = $errors;
        }

        self::assertSame(5, $result);
    }

    /**
     * `last_error` holds the error of the last query alone
     */
    #[Test]
    public function tellsAFailureOfAnyQueryOfAFunction(): void
    {
        $database = self::database();

        $this->expectException(ObjectReadException::class);
        $this->expectExceptionMessage('zminna_missing_table');

        self::withBrokenQueries(
            'SELECT 2',
            static fn() => Database::current()->resultOf(
                static function () use ($database): void {
                    $database->query('SELECT 2');
                    $database->query('SELECT 3');
                },
            ),
        );
    }

    /**
     * `wpdb` sends no text whose characters the table cannot hold
     */
    #[Test]
    public function tellsAReadByATextThatTheDatabaseCannotHold(): void
    {
        $this->expectException(ObjectReadException::class);
        $this->expectExceptionMessage('invalid data');

        Database::current()->rows(
            'SELECT ID FROM %i WHERE post_title = %s',
            [self::database()->posts, "\xFF"],
        );
    }

    /**
     * a function that takes its answer from the cache or from a plugin
     * leaves the error of the last query of other code as it is
     */
    #[Test]
    public function takesNoEarlierFailureForThatOfAFunction(): void
    {
        self::withBrokenQueries(
            'SELECT 2',
            static fn() => self::database()->query('SELECT 2'),
        );
        self::assertNotSame('', self::database()->last_error);

        self::assertNull(
            Database::current()->resultOf(static fn(): null => null),
        );
    }
}
