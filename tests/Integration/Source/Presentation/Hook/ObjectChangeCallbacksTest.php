<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Presentation\Hook;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Shared\Domain\ObjectType;
use Polunich\Zminna\Shared\Infrastructure\WordPressSites;
use Polunich\Zminna\Source\Presentation\Hook\ObjectChangeCallbacks;
use Polunich\Zminna\Tests\Integration\ActionSpy;
use Polunich\Zminna\Tests\Integration\Source\AnnouncementTestCase;

final class ObjectChangeCallbacksTest extends AnnouncementTestCase
{
    /**
     * @return iterable<string, array{ObjectType}>
     */
    public static function types(): iterable
    {
        foreach (ObjectType::cases() as $type) {
            yield $type->value => [$type];
        }
    }

    #[Test]
    #[DataProvider('types')]
    public function announcesAMetaKeyAdded(ObjectType $type): void
    {
        $id = self::createObject($type);
        $announcements = self::listen();

        add_metadata($type->value, $id, 'zminna_quantity', '10');

        self::assertSame(
            [[$type->value, [self::meta($id, 'zminna_quantity')]]],
            $announcements->calls,
        );
    }

    #[Test]
    #[DataProvider('types')]
    public function announcesAMetaKeyAddedAfterACallbackThatRemovesItself(
        ObjectType $type,
    ): void {
        $id = self::createObject($type);
        $announcements = self::listen();
        self::addCallbackThatRemovesItself("added_{$type->value}_meta", 8);

        add_metadata($type->value, $id, 'zminna_quantity', '10');

        self::assertSame(
            [[$type->value, [self::meta($id, 'zminna_quantity')]]],
            $announcements->calls,
        );
    }

    #[Test]
    #[DataProvider('types')]
    public function announcesAMetaKeyUpdated(ObjectType $type): void
    {
        $id = self::createObject($type);
        add_metadata($type->value, $id, 'zminna_quantity', '10');
        $announcements = self::listen();

        update_metadata($type->value, $id, 'zminna_quantity', '12');

        self::assertSame(
            [[$type->value, [self::meta($id, 'zminna_quantity')]]],
            $announcements->calls,
        );
    }

    /**
     * a plugin that keeps metas in a table of its own
     * may give them IDs of another kind
     */
    #[Test]
    public function announcesAMetaKeyWhoseActionGivesNoIdOfAMeta(): void
    {
        $announcements = self::listen();

        do_action('updated_post_meta', 'a1b2', 5, 'price', '10');

        self::assertSame(
            [['post', [['id' => '5', 'meta' => 'price']]]],
            $announcements->calls,
        );
    }

    #[Test]
    #[DataProvider('types')]
    public function announcesAMetaKeyDeletedFromAnObject(ObjectType $type): void
    {
        $id = self::createObject($type);
        add_metadata($type->value, $id, 'zminna_quantity', '10');
        $announcements = self::listen();

        delete_metadata($type->value, $id, 'zminna_quantity');

        self::assertSame(
            [[$type->value, [self::meta($id, 'zminna_quantity')]]],
            $announcements->calls,
        );
    }

    #[Test]
    #[DataProvider('types')]
    public function announcesAMetaDeletedByItsId(ObjectType $type): void
    {
        $id = self::createObject($type);
        $metaId = add_metadata($type->value, $id, 'zminna_quantity', '10');
        self::assertIsInt($metaId);
        $announcements = self::listen();

        delete_metadata_by_mid($type->value, $metaId);

        self::assertSame(
            [[$type->value, [self::meta($id, 'zminna_quantity')]]],
            $announcements->calls,
        );
    }

    #[Test]
    #[DataProvider('types')]
    public function announcesAMetaUpdatedByItsId(ObjectType $type): void
    {
        $id = self::createObject($type);
        $metaId = add_metadata($type->value, $id, 'zminna_quantity', '10');
        self::assertIsInt($metaId);
        $announcements = self::listen();

        update_metadata_by_mid($type->value, $metaId, '12');

        self::assertSame(
            [[$type->value, [self::meta($id, 'zminna_quantity')]]],
            $announcements->calls,
        );
    }

    #[Test]
    #[DataProvider('types')]
    public function announcesTheOldKeyOfARenamedMeta(ObjectType $type): void
    {
        $id = self::createObject($type);
        $metaId = add_metadata($type->value, $id, 'zminna_quantity', '10');
        self::assertIsInt($metaId);
        $announcements = self::listen();

        update_metadata_by_mid($type->value, $metaId, '10', 'zminna_status');

        self::assertSame(
            [[
                $type->value,
                [
                    self::meta($id, 'zminna_status'),
                    self::meta($id, 'zminna_quantity'),
                ],
            ]],
            $announcements->calls,
        );
    }

    #[Test]
    public function announcesTheOldKeyOfARenameOnce(): void
    {
        $id = self::createObject(ObjectType::Post);
        $metaId = add_post_meta($id, 'zminna_quantity', '10');
        self::assertIsInt($metaId);
        update_metadata_by_mid('post', $metaId, '10', 'zminna_status');
        $announcements = self::listen();
        update_metadata_by_mid('post', $metaId, '11', 'zminna_name');

        update_metadata_by_mid('post', $metaId, '12');

        self::assertSame(
            [
                [
                    'post',
                    [
                        self::meta($id, 'zminna_name'),
                        self::meta($id, 'zminna_status'),
                    ],
                ],
                ['post', [self::meta($id, 'zminna_name')]],
            ],
            $announcements->calls,
        );
    }

    /**
     * a callback of a rename stores another value under the old key first
     */
    #[Test]
    public function announcesTheOldKeyAfterAnUpdateInsideTheRename(): void
    {
        $id = self::createObject(ObjectType::Post);
        $metaId = add_post_meta($id, 'zminna_quantity', '10');
        self::assertIsInt($metaId);
        $announcements = self::listen();
        $callback = static function () use ($id, &$callback): void {
            self::assertIsCallable($callback);
            remove_action('update_post_meta', $callback);
            update_post_meta($id, 'zminna_quantity', '11');
        };
        add_action('update_post_meta', $callback);

        update_metadata_by_mid('post', $metaId, '12', 'zminna_status');

        self::assertSame(
            [
                ['post', [self::meta($id, 'zminna_quantity')]],
                [
                    'post',
                    [
                        self::meta($id, 'zminna_status'),
                        self::meta($id, 'zminna_quantity'),
                    ],
                ],
            ],
            $announcements->calls,
        );
    }

    #[Test]
    public function announcesOneKeyForAnUpdateByIdThatKeepsTheKey(): void
    {
        $id = self::createObject(ObjectType::Post);
        $metaId = add_post_meta($id, 'zminna_quantity', '10');
        self::assertIsInt($metaId);
        $announcements = self::listen();

        update_metadata_by_mid('post', $metaId, '12', 'zminna_quantity');

        self::assertSame(
            [['post', [self::meta($id, 'zminna_quantity')]]],
            $announcements->calls,
        );
    }

    #[Test]
    public function announcesNoOldKeyWhenAFilterStopsTheRename(): void
    {
        $id = self::createObject(ObjectType::Post);
        $metaId = add_post_meta($id, 'zminna_quantity', '10');
        self::assertIsInt($metaId);
        $announcements = self::listen();
        $stop = static fn(): bool => true;
        add_filter('update_post_metadata_by_mid', $stop);
        update_metadata_by_mid('post', $metaId, '10', 'zminna_status');
        remove_filter('update_post_metadata_by_mid', $stop);

        update_metadata_by_mid('post', $metaId, '12');

        self::assertSame(
            [['post', [self::meta($id, 'zminna_quantity')]]],
            $announcements->calls,
        );
    }

    #[Test]
    #[DataProvider('types')]
    public function announcesEveryValueForAKeyDeletedFromEveryObject(
        ObjectType $type,
    ): void {
        $id = self::createObject($type);
        add_metadata($type->value, $id, 'zminna_quantity', '10');
        $announcements = self::listen();

        delete_metadata($type->value, 0, 'zminna_quantity', '', true);

        self::assertSame([[$type->value, null]], $announcements->calls);
    }

    /**
     * each deletion from every object that deletes nothing,
     * and each deletion of one meta that may follow it
     *
     * @return iterable<
     *     string,
     *     array{\Closure(): mixed, \Closure(int, int): mixed}
     * >
     */
    public static function deletionsAfterADeletionOfNothing(): iterable
    {
        $findingNone = static fn(): mixed => delete_metadata(
            'post',
            0,
            'zminna_quantity',
            'another value',
            true,
        );
        $stopped = static function (): mixed {
            $stop = static fn(): bool => true;
            add_filter('delete_post_metadata', $stop);
            $deleted = delete_metadata('post', 0, 'zminna_quantity', '', true);
            remove_filter('delete_post_metadata', $stop);

            return $deleted;
        };
        $byObject = static fn(int $id, int $metaId): mixed
            => delete_metadata('post', $id, 'zminna_quantity');
        $byId = static fn(int $id, int $metaId): mixed
            => delete_metadata_by_mid('post', $metaId);
        yield 'finding none, then by object' => [$findingNone, $byObject];
        yield 'finding none, then by ID' => [$findingNone, $byId];
        yield 'stopped, then by object' => [$stopped, $byObject];
        yield 'stopped, then by ID' => [$stopped, $byId];
    }

    /**
     * @param \Closure(): mixed $deletionOfNothing
     * @param \Closure(int, int): mixed $deletion
     */
    #[Test]
    #[DataProvider('deletionsAfterADeletionOfNothing')]
    public function announcesOneKeyAfterADeletionFromEveryObjectOfNothing(
        \Closure $deletionOfNothing,
        \Closure $deletion,
    ): void {
        $id = self::createObject(ObjectType::Post);
        $metaId = add_post_meta($id, 'zminna_quantity', '10');
        self::assertIsInt($metaId);
        $announcements = self::listen();
        $deletionOfNothing();
        self::assertSame(['10'], get_post_meta($id, 'zminna_quantity'));

        $deletion($id, $metaId);

        self::assertSame(
            [['post', [self::meta($id, 'zminna_quantity')]]],
            $announcements->calls,
        );
    }

    /**
     * the deletions that a callback makes
     * inside the deletion of `zminna_quantity` from every object:
     * of the meta `zminna_status`, or of nothing
     *
     * @return iterable<string, array{string, \Closure(int, int): mixed}>
     */
    public static function deletionsInsideADeletion(): iterable
    {
        $deletions = [
            'by ID' => static fn(int $id, int $metaId): mixed
                => delete_metadata_by_mid('post', $metaId),
            'by object' => static fn(int $id, int $metaId): mixed
                => delete_metadata('post', $id, 'zminna_status'),
            'of nothing' => static fn(int $id, int $metaId): mixed
                => delete_metadata('post', $id, 'zminna_quantity', 'none'),
        ];

        foreach (['delete_post_metadata', 'delete_post_meta'] as $hook) {
            foreach ($deletions as $name => $deletion) {
                yield "{$name} in {$hook}" => [$hook, $deletion];
            }
        }
    }

    /**
     * @param \Closure(int, int): mixed $deletion
     */
    #[Test]
    #[DataProvider('deletionsInsideADeletion')]
    public function announcesEveryValueAroundADeletionInsideTheDeletion(
        string $hook,
        \Closure $deletion,
    ): void {
        $id = self::createObject(ObjectType::Post);
        add_post_meta($id, 'zminna_quantity', '10');
        $metaId = add_post_meta($id, 'zminna_status', 'sold');
        self::assertIsInt($metaId);
        $announcements = self::listen();
        $callback = static function (mixed $value) use (
            $hook,
            $deletion,
            $id,
            $metaId,
            &$callback,
        ): mixed {
            self::assertIsCallable($callback);
            remove_filter($hook, $callback, 20);
            $deletion($id, $metaId);

            return $value;
        };
        add_filter($hook, $callback, 20);

        delete_metadata('post', 0, 'zminna_quantity', '', true);

        self::assertContains(['post', null], $announcements->calls);
    }

    /**
     * a callback deletes the meta of one object by its ID,
     * as a deletion from every object begins
     */
    #[Test]
    public function announcesADeletionInsideOneFromEveryObjectByItsKey(): void
    {
        $id = self::createObject(ObjectType::Post);
        add_post_meta($id, 'zminna_quantity', '10');
        $metaId = add_post_meta($id, 'zminna_status', 'sold');
        self::assertIsInt($metaId);
        $callback = static function () use ($metaId, &$callback): void {
            self::assertIsCallable($callback);
            remove_action('delete_post_meta', $callback, 5);
            delete_metadata_by_mid('post', $metaId);
        };
        add_action('delete_post_meta', $callback, 5);
        $announcements = self::listen();

        delete_metadata('post', 0, 'zminna_quantity', '', true);

        self::assertSame(
            [['post', [self::meta($id, 'zminna_status')]], ['post', null]],
            $announcements->calls,
        );
    }

    /**
     * `delete_metadata()` ignores the ID of an object
     * where it deletes the key from every one
     */
    #[Test]
    public function announcesEveryValueForADeletionThatNamesAnObject(): void
    {
        $id = self::createObject(ObjectType::Post);
        add_post_meta($id, 'zminna_quantity', '10');
        $announcements = self::listen();

        delete_metadata('post', $id, 'zminna_quantity', '', true);

        self::assertSame([['post', null]], $announcements->calls);
    }

    /**
     * a plugin that copies posts across a network
     * renames the meta of the copy with that of the post,
     * and each site numbers its metas from 1
     */
    #[Test]
    public function keepsARenamedMetaApartFromThatOfAnotherSite(): void
    {
        self::skipWithoutNetwork();
        $id = self::createObject(ObjectType::Post);
        $siteId = self::factory()->blog->create();
        $metaId = 1_000_000;
        self::addMeta($metaId, $id, 'zminna_quantity');
        switch_to_blog($siteId);
        self::addMeta($metaId, $id, 'zminna_name');
        restore_current_blog();
        $announcements = self::listen();
        $callback = static function () use ($metaId, $siteId, &$callback): void {
            self::assertIsCallable($callback);
            remove_action('update_post_meta', $callback);
            switch_to_blog($siteId);
            update_metadata_by_mid('post', $metaId, '10', 'zminna_title');
            restore_current_blog();
        };
        add_action('update_post_meta', $callback);

        update_metadata_by_mid('post', $metaId, '10', 'zminna_status');

        self::assertSame(
            [
                [
                    'post',
                    [
                        self::meta($id, 'zminna_title'),
                        self::meta($id, 'zminna_name'),
                    ],
                ],
                [
                    'post',
                    [
                        self::meta($id, 'zminna_status'),
                        self::meta($id, 'zminna_quantity'),
                    ],
                ],
            ],
            $announcements->calls,
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function keysThatNoTagNames(): iterable
    {
        yield 'a key with a space at its end' => ['zminna '];
        yield 'a key with two spaces in a row' => ['zminna  quantity'];
        yield 'a key of two lines' => ["zminna\nquantity"];
        yield 'a key with a character reference' => ['zminna&amp;quantity'];
    }

    #[Test]
    #[DataProvider('keysThatNoTagNames')]
    public function announcesNoKeyThatNoTagNames(string $key): void
    {
        $id = self::createObject(ObjectType::Post);
        $announcements = self::listen();

        add_post_meta($id, $key, '10');
        delete_post_meta($id, $key);

        self::assertSame([], $announcements->calls);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function keysOfAnyText(): iterable
    {
        yield 'a dot' => ['zminna.quantity'];
        yield 'a space' => ['zminna quantity'];
        yield 'a slash and two hyphens' => ['zminna/quantity--b'];
        yield 'letters outside ASCII' => ["zminna \u{0446}\u{0456}\u{043D}"];
        yield 'signs of HTML' => ['zminna <b> & "c"'];
    }

    #[Test]
    #[DataProvider('keysOfAnyText')]
    public function announcesAKeyOfAnyText(string $key): void
    {
        $id = self::createObject(ObjectType::Post);
        $announcements = self::listen();

        add_post_meta($id, $key, '10');

        self::assertSame(
            [['post', [self::meta($id, $key)]]],
            $announcements->calls,
        );
    }

    /**
     * PHP compares the keys `01` and `1` as equal numbers;
     * a rename tells them apart as strings
     */
    #[Test]
    public function announcesBothKeysOfARenameBetweenKeysEqualAsNumbers(): void
    {
        $id = self::createObject(ObjectType::Post);
        $metaId = add_post_meta($id, '1', '10');
        self::assertIsInt($metaId);
        $announcements = self::listen();

        update_metadata_by_mid('post', $metaId, '10', '01');

        self::assertSame(
            [['post', [self::meta($id, '01'), self::meta($id, '1')]]],
            $announcements->calls,
        );
    }

    /**
     * IDs in forms that `_validate_cache_id()` refuses, or below 1
     *
     * @return iterable<string, array{mixed}>
     */
    public static function idsOfNoObject(): iterable
    {
        yield 'zero' => [0];
        yield 'a negative number' => [-1];
        yield 'a fraction' => ['1.5'];
        yield 'a word' => ['one'];
        yield 'a sign' => ['+12'];
        yield 'a leading zero' => ['012'];
        yield 'a space before' => [' 12'];
        yield 'a space after' => ['12 '];
        yield 'a tab before' => ["\t12"];
        yield 'a line feed after' => ["12\n"];
        yield 'past the largest integer' => ['9' . PHP_INT_MAX];
    }

    #[Test]
    #[DataProvider('idsOfNoObject')]
    public function announcesNothingForAnIdThatNamesNoObject(mixed $id): void
    {
        $announcements = self::listen();

        do_action('clean_post_cache', $id, null);
        do_action('added_post_meta', 1, $id, 'zminna_quantity', '10');

        self::assertSame([], $announcements->calls);
    }

    #[Test]
    public function announcesAnObjectWhoseIdIsGivenAsAString(): void
    {
        $id = self::createObject(ObjectType::Comment);
        $announcements = self::listen();

        do_action('clean_comment_cache', (string) $id);
        do_action(
            'added_comment_meta',
            1,
            (string) $id,
            'zminna_quantity',
            '10',
        );

        self::assertSame(
            [
                ['comment', [self::object($id)]],
                ['comment', [self::meta($id, 'zminna_quantity')]],
            ],
            $announcements->calls,
        );
    }

    #[Test]
    #[DataProvider('types')]
    public function announcesEveryValueOfAnObjectThatChanged(
        ObjectType $type,
    ): void {
        $id = self::createObject($type);
        $announcements = self::listen();

        self::cleanCache($type, $id);

        self::assertSame(
            [[$type->value, [self::object($id)]]],
            $announcements->calls,
        );
    }

    #[Test]
    public function announcesEveryValueOfEachTermWhoseCacheIsCleaned(): void
    {
        $ids = [
            self::createObject(ObjectType::Term),
            self::createObject(ObjectType::Term),
        ];
        $announcements = self::listen();

        clean_term_cache($ids, 'post_tag');

        self::assertSame(
            [['term', [self::object($ids[0]), self::object($ids[1])]]],
            $announcements->calls,
        );
    }

    #[Test]
    public function announcesEveryValueOfAPostWhenItIsUpdated(): void
    {
        $id = self::createObject(ObjectType::Post);
        $announcements = self::listen();

        wp_update_post(['ID' => $id, 'post_title' => 'another title']);

        self::assertContains(
            ['post', [self::object($id)]],
            $announcements->calls,
        );
    }

    #[Test]
    public function announcesAUserWhoseActionGivesNoUser(): void
    {
        $announcements = self::listen();

        do_action('clean_user_cache', 5, null);

        self::assertSame([['user', [self::object(5)]]], $announcements->calls);
    }

    /**
     * where the media library attaches media to a post,
     * WordPress cleans their cache by `clean_attachment_cache()`,
     * which fires an action of its own, not `clean_post_cache`
     */
    #[Test]
    public function announcesAnAttachmentWhoseCacheIsCleaned(): void
    {
        $announcements = self::listen();

        clean_attachment_cache(5);

        self::assertSame([['post', [self::object(5)]]], $announcements->calls);
    }

    /**
     * the arguments of a tag that reads the meta key of the object
     *
     * @return array<string, string>
     */
    private static function meta(int|string $id, string $key): array
    {
        return ['id' => (string) $id, 'meta' => $key];
    }

    /**
     * stores the meta of the post under the ID on the current site
     */
    private static function addMeta(int $metaId, int $id, string $key): void
    {
        self::database()->insert(self::database()->postmeta, [
            'meta_id' => $metaId,
            'post_id' => $id,
            'meta_key' => $key,
            'meta_value' => '10',
        ]);
    }

    private static function listen(): ActionSpy
    {
        (new ObjectChangeCallbacks(
            self::objectAnnouncer(),
            self::metaChangeTracker(),
            new WordPressSites(),
        ))->addHooks();

        return self::announcements();
    }

    private static function createObject(ObjectType $type): int
    {
        return match ($type) {
            ObjectType::Post => self::factory()->post->create(),
            ObjectType::Term => self::factory()->term->create(),
            ObjectType::Comment => self::factory()->comment->create(),
            ObjectType::User => self::factory()->user->create(),
        };
    }

    private static function cleanCache(ObjectType $type, int $id): void
    {
        match ($type) {
            ObjectType::Post => clean_post_cache($id),
            ObjectType::Term => clean_term_cache($id, 'post_tag'),
            ObjectType::Comment => clean_comment_cache($id),
            ObjectType::User => clean_user_cache($id),
        };
    }
}
