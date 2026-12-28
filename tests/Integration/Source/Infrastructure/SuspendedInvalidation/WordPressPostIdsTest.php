<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Infrastructure\SuspendedInvalidation;

use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Shared\Application\ObjectReadException;
use Polunich\Zminna\Source\Infrastructure\SuspendedInvalidation\WordPressPostIds;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

final class WordPressPostIdsTest extends WordPressTestCase
{
    /**
     * WordPress gives the parent of a deleted page to its child pages,
     * those in the trash too, and to its attachments,
     * which are not of its type
     */
    #[Test]
    public function givesTheChildrenOfAPostOfAHierarchicalType(): void
    {
        $parentId = self::page();
        $childId = self::page(['post_parent' => $parentId]);
        $trashedId = self::page([
            'post_parent' => $parentId,
            'post_status' => 'trash',
        ]);
        self::page(['post_parent' => $childId]);
        self::factory()->attachment->create(['post_parent' => $parentId]);

        self::assertEqualsCanonicalizing(
            [$childId, $trashedId],
            (new WordPressPostIds())->childrenOf($parentId),
        );
    }

    #[Test]
    public function givesNoChildrenOfAPostOfAnotherTypeOrOfNone(): void
    {
        $parentId = self::factory()->post->create();
        self::factory()->post->create(['post_parent' => $parentId]);
        $postIds = new WordPressPostIds();

        self::assertSame([], $postIds->childrenOf($parentId));
        self::assertSame([], $postIds->childrenOf(PHP_INT_MAX));
    }

    /**
     * WordPress reads the type of a post that its cache does not hold,
     * and gives none where the read fails, as for no post
     */
    #[Test]
    public function failsToFindTheChildrenOfAPostWhoseTypeItCannotRead(): void
    {
        $parentId = self::page();
        self::page(['post_parent' => $parentId]);
        clean_post_cache($parentId);

        $this->expectException(ObjectReadException::class);

        self::withBrokenQueries(
            "WHERE ID = {$parentId}",
            static fn() => (new WordPressPostIds())->childrenOf($parentId),
        );
    }

    /**
     * WordPress gives every post of a deleted user to another one,
     * those of a type whose plugin is gone included
     */
    #[Test]
    public function givesThePostsOfEveryTypeAndStatusOfAnAuthor(): void
    {
        register_post_type('zminna_note', ['public' => false]);
        $authorId = self::factory()->user->create();
        $ids = [
            self::page(['post_author' => $authorId]),
            self::page([
                'post_author' => $authorId,
                'post_status' => 'trash',
            ]),
            self::factory()->post->create([
                'post_type' => 'zminna_note',
                'post_author' => $authorId,
            ]),
        ];
        unregister_post_type('zminna_note');
        self::page();

        self::assertEqualsCanonicalizing(
            $ids,
            (new WordPressPostIds())->ofAuthor($authorId),
        );
    }

    /**
     * a draft counts as well, which `count_user_posts()` leaves out
     */
    #[Test]
    public function tellsWhetherAUserIsTheAuthorOfAPost(): void
    {
        $authorId = self::factory()->user->create();
        self::page(['post_author' => $authorId, 'post_status' => 'draft']);
        $postIds = new WordPressPostIds();

        self::assertTrue($postIds->hasAnyOfAuthor($authorId));
        self::assertFalse(
            $postIds->hasAnyOfAuthor(self::factory()->user->create()),
        );
    }

    /**
     * WordPress writes the author through SQL
     */
    #[Test]
    public function readsThePostsAfreshEachTime(): void
    {
        $database = $GLOBALS['wpdb'];
        self::assertInstanceOf(\wpdb::class, $database);
        $authorId = self::factory()->user->create();
        $id = self::page(['post_author' => $authorId]);
        $postIds = new WordPressPostIds();

        $before = $postIds->ofAuthor($authorId);
        $database->update(
            $database->posts,
            ['post_author' => self::factory()->user->create()],
            ['ID' => $id],
        );

        self::assertSame([$id], $before);
        self::assertSame([], $postIds->ofAuthor($authorId));
    }

    /**
     * @param array<string, mixed> $fields
     */
    private static function page(array $fields = []): int
    {
        return self::factory()->post->create(
            [...$fields, 'post_type' => 'page'],
        );
    }
}
