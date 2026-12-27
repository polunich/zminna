<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Infrastructure\ObjectChange;

use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Source\Infrastructure\Object\Posts;
use Polunich\Zminna\Source\Infrastructure\ObjectChange\WordPressCacheCleaning;
use Polunich\Zminna\Tests\Integration\Source\Infrastructure\Object\WordPressObjectsTestCase;

final class WordPressCacheCleaningTest extends WordPressObjectsTestCase
{
    #[Test]
    public function tellsWhetherWordPressCleansItsCachesAndLeavesItSo(): void
    {
        $cacheCleaning = new WordPressCacheCleaning();

        self::assertFalse($cacheCleaning->isSuspended());
        self::assertFalse($cacheCleaning->isSuspended());

        wp_suspend_cache_invalidation();

        try {
            self::assertTrue($cacheCleaning->isSuspended());
            self::assertTrue($cacheCleaning->isSuspended());
        } finally {
            wp_suspend_cache_invalidation(false);
        }
    }
    /**
     * a change of the parent through SQL leaves the cache of WordPress
     * as it is: the attachment with its former parent,
     * and the attachments of the post that a query found before it
     */
    #[Test]
    public function cleansTheAttachmentsThatTheCacheDoesNotGiveThePost(): void
    {
        $post = self::post(self::factory()->post->create());
        $attachment = self::attachment(0);
        self::assertSame([], [...Posts::attachmentIds([$post->ID])]);
        self::database()->update(
            self::database()->posts,
            ['post_parent' => $post->ID],
            ['ID' => $attachment->ID],
        );
        self::assertSame(0, self::post($attachment->ID)->post_parent);

        (new WordPressCacheCleaning())->cleanAttachments($post->ID);

        self::assertSame(
            $post->ID,
            self::post($attachment->ID)->post_parent,
        );
    }
}
