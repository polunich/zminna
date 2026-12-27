<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Infrastructure\Object;

use Polunich\Zminna\Source\Domain\Object\PostChange;
use Polunich\Zminna\Source\Infrastructure\Object\WordPressObjects;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

/**
 * creates objects of WordPress,
 * and asks a `WordPressObjects` what a visitor sees of them
 */
abstract class WordPressObjectsTestCase extends WordPressTestCase
{
    /**
     * the IDs of those among the objects that a visitor sees, in their order
     *
     * @template O of \WP_Post|\WP_Term|\WP_Comment|\WP_User
     *
     * @param WordPressObjects<O> $objectsOfType
     * @param list<O> $objects
     *
     * @return list<int>
     */
    protected static function publicIds(
        WordPressObjects $objectsOfType,
        array $objects,
    ): array {
        $byId = [];

        foreach ($objects as $object) {
            $byId[self::id($object)] = $object;
        }

        return array_keys($objectsOfType->publicIds($byId));
    }

    /**
     * the fields of the object that a visitor sees, sorted by name
     *
     * @template O of object
     *
     * @param WordPressObjects<O> $objectsOfType
     * @param O $object
     *
     * @return list<string>
     */
    protected static function shownFields(
        WordPressObjects $objectsOfType,
        object $object,
    ): array {
        $shown = array_values(array_filter(
            array_keys($objectsOfType->fields($object)),
            static fn(string $name): bool
                => $objectsOfType->showsField($object, $name),
        ));
        sort($shown, SORT_STRING);

        return $shown;
    }

    /**
     * a change of the fields of the post, and of no other
     */
    protected static function change(
        int $postId,
        string ...$fields,
    ): PostChange {
        return PostChange::between(
            $postId,
            array_fill_keys($fields, 'before'),
            array_fill_keys($fields, 'after'),
        );
    }

    protected static function post(int $id): \WP_Post
    {
        $post = get_post($id);
        self::assertInstanceOf(\WP_Post::class, $post);

        return $post;
    }

    protected static function attachment(int $parentId): \WP_Post
    {
        return self::post(self::factory()->attachment->create([
            'post_parent' => $parentId,
            'post_mime_type' => 'image/jpeg',
        ]));
    }

    protected static function term(int $id): \WP_Term
    {
        $term = get_term($id);
        self::assertInstanceOf(\WP_Term::class, $term);

        return $term;
    }

    /**
     * a comment of the post with the fields,
     * approved where they do not say otherwise
     *
     * @param array<string, string> $fields
     */
    protected static function comment(int $postId, array $fields = []): \WP_Comment
    {
        $comment = get_comment(self::factory()->comment->create([
            'comment_post_ID' => $postId,
            'comment_approved' => '1',
            ...$fields,
        ]));
        self::assertInstanceOf(\WP_Comment::class, $comment);

        return $comment;
    }

    protected static function user(int $id): \WP_User
    {
        $user = get_userdata($id);
        self::assertInstanceOf(\WP_User::class, $user);

        return $user;
    }

    private static function id(
        \WP_Post|\WP_Term|\WP_Comment|\WP_User $object,
    ): int {
        return match (true) {
            $object instanceof \WP_Term => $object->term_id,
            $object instanceof \WP_Comment => (int) $object->comment_ID,
            default => $object->ID,
        };
    }
}
