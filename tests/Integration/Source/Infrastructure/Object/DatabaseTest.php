<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Infrastructure\Object;

use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Source\Application\ObjectChange\ObjectReadException;
use Polunich\Zminna\Source\Infrastructure\Object\Database;

final class DatabaseTest extends WordPressObjectsTestCase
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
