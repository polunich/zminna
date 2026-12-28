<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Presentation\Hook;

use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Shared\Infrastructure\WordPressSites;
use Polunich\Zminna\Source\Presentation\Hook\PostReassignmentCallbacks;
use Polunich\Zminna\Tests\Integration\ActionSpy;
use Polunich\Zminna\Tests\Integration\Source\AnnouncementTestCase;

final class PostReassignmentCallbacksTest extends AnnouncementTestCase
{
    /**
     * a listener that reads the values anew gets those after the change:
     * WordPress gives the posts of the deleted user
     * to another one through SQL
     */
    #[Test]
    public function announcesTheUserWhoTakesOverThePostsOfADeletedOne(): void
    {
        [$deletedId, $newId] = self::authorAndSuccessor();
        $seen = self::visibilityWhenAnnounced($newId);
        self::listen();

        wp_delete_user($deletedId, $newId);

        self::assertSame([true], $seen->getArrayCopy());
    }

    #[Test]
    public function announcesNoUserForADeletedOneWhosePostsGoToNobody(): void
    {
        $id = self::factory()->user->create();
        $announcements = self::listen();

        wp_delete_user($id);

        self::assertSame([], $announcements->calls);
    }

    /**
     * only a network removes a user from a site.
     * WordPress cleans the cache of the user at the end of the removal,
     * which no action tells, and a callback of the action before the removal
     * may clean it earlier
     */
    #[Test]
    public function announcesTheUserWhoTakesOverThePostsOfARemovedOne(): void
    {
        self::skipWithoutNetwork();
        [$removedId, $newId] = self::authorAndSuccessor();
        self::listen();
        $seen = self::visibilityWhenAnnounced($newId);
        add_action(
            'remove_user_from_blog',
            static fn() => clean_user_cache($removedId),
            20,
        );

        remove_user_from_blog($removedId, get_current_blog_id(), $newId);

        self::assertSame([false, true], $seen->getArrayCopy());
    }

    /**
     * a callback of the removal of a user from a site
     * removes the user from another site, for another successor
     */
    #[Test]
    public function keepsARemovedUserApartOnEachSite(): void
    {
        self::skipWithoutNetwork();
        [$removedId, $newId] = self::authorAndSuccessor();
        $otherNewId = self::factory()->user->create();
        $siteId = self::factory()->blog->create();
        add_user_to_blog($siteId, $removedId, 'author');
        $announcements = self::listen();
        $isRemoved = false;
        add_action(
            'remove_user_from_blog',
            static function () use (
                $removedId,
                $siteId,
                $otherNewId,
                &$isRemoved,
            ): void {
                if ($isRemoved) {
                    return;
                }

                $isRemoved = true;
                remove_user_from_blog($removedId, $siteId, $otherNewId);
            },
            20,
        );

        remove_user_from_blog($removedId, get_current_blog_id(), $newId);

        self::assertContains(
            ['user', [self::object($newId)]],
            $announcements->calls,
        );
    }

    private static function listen(): ActionSpy
    {
        (new PostReassignmentCallbacks(
            self::objectAnnouncer(),
            new WordPressSites(),
        ))->addHooks();

        return self::announcements();
    }

    /**
     * the IDs of an author with a published post and of a user without one
     *
     * @return array{int, int}
     */
    private static function authorAndSuccessor(): array
    {
        $authorId = self::factory()->user->create();
        $newId = self::factory()->user->create();
        self::factory()->post->create(['post_author' => $authorId]);
        self::assertFalse(self::isPublicAuthor($newId));

        return [$authorId, $newId];
    }

    /**
     * whether a visitor sees the user, at each announcement of the user
     *
     * @return \ArrayObject<int, bool>
     */
    private static function visibilityWhenAnnounced(int $id): \ArrayObject
    {
        /** @var \ArrayObject<int, bool> $seen */
        $seen = new \ArrayObject();
        add_action(
            'zminna_values_changed',
            static function (
                string $source,
                ?array $argumentSets,
            ) use ($id, $seen): void {
                if (
                    $source === 'user'
                    && self::arguments($argumentSets) === [self::object($id)]
                ) {
                    $seen[] = self::isPublicAuthor($id);
                }
            },
            10,
            2,
        );

        return $seen;
    }
}
