<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Infrastructure\DependentObject;

use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Source\Domain\Object\PostChange;
use Polunich\Zminna\Source\Infrastructure\DependentObject\WordPressStoredPosts;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

final class WordPressStoredPostsTest extends WordPressTestCase
{
    /**
     * a change compares them with the fields of a `WP_Post`
     */
    #[Test]
    public function givesTheFieldsAsAPostOfWordPressHoldsThem(): void
    {
        $post = self::factory()->post->create_and_get([
            'post_type' => 'page',
            'post_author' => self::factory()->user->create(),
            'post_parent' => self::factory()->post->create(
                ['post_type' => 'page'],
            ),
            'post_password' => "it's",
        ]);
        self::assertInstanceOf(\WP_Post::class, $post);
        $stored = get_object_vars($post);

        $fields = (array) (new WordPressStoredPosts())->fields($post->ID);

        self::assertEqualsCanonicalizing(
            PostChange::FIELDS,
            array_keys($fields),
        );

        foreach ($fields as $name => $value) {
            self::assertSame($stored[$name], $value, $name);
        }
    }

    #[Test]
    public function readsTheFieldsOfAChangeAlone(): void
    {
        $id = self::factory()->post->create();

        (new WordPressStoredPosts())->fields($id);

        $rows = array_map(
            get_object_vars(...),
            self::database()->last_result ?? [],
        );
        self::assertCount(1, $rows);
        self::assertEqualsCanonicalizing(
            PostChange::FIELDS,
            array_keys($rows[0]),
        );
    }

    /**
     * WordPress leaves a post in its cache as it was
     * while an import suspends the cleaning
     */
    #[Test]
    public function readsThePostPastTheCache(): void
    {
        $id = self::factory()->post->create(['post_status' => 'draft']);
        self::assertSame('draft', get_post_status($id));
        wp_suspend_cache_invalidation();
        wp_update_post(['ID' => $id, 'post_status' => 'publish']);
        wp_suspend_cache_invalidation(false);

        $fields = (new WordPressStoredPosts())->fields($id);

        self::assertSame('publish', $fields['post_status'] ?? null);
        self::assertSame('draft', get_post_status($id));
    }

    #[Test]
    public function givesNoFieldsWithoutAPost(): void
    {
        self::assertNull((new WordPressStoredPosts())->fields(PHP_INT_MAX));
    }
}
