<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Infrastructure\Object;

use Polunich\Zminna\Shared\Domain\ObjectType;
use Polunich\Zminna\Shared\Infrastructure\Database;
use Polunich\Zminna\Source\Domain\Object\PostChange;

/**
 * the comments of every comment type
 *
 * @internal
 *
 * @extends WordPressObjects<\WP_Comment>
 */
final readonly class Comments extends WordPressObjects
{
    /**
     * the fields that the REST API shows: not the email address,
     * the IP address and the user agent of the author
     */
    private const FIELDS = [
        'comment_ID',
        'comment_post_ID',
        'comment_parent',
        'comment_author',
        'comment_author_url',
        'comment_date',
        'comment_date_gmt',
        'comment_content',
        'comment_approved',
        'comment_type',
        'user_id',
    ];

    /**
     * the types of the comments that the REST API keeps
     * from a visitor who is not logged in, even when they are approved
     */
    private const PRIVATE_TYPES = ['note', 'reaction'];

    public function type(): ObjectType
    {
        return ObjectType::Comment;
    }

    public function label(): string
    {
        return __('comment', 'zminna');
    }

    public function sensitiveNames(): array
    {
        return [
            'comment_author_email',
            'comment_author_IP',
            'comment_agent',
        ];
    }

    public function prime(array $ids): void
    {
        _prime_comment_caches($ids, true);
    }

    public function object(int $id): ?object
    {
        $comment = get_comment($id);

        return $comment instanceof \WP_Comment ? $comment : null;
    }

    /**
     * the comments that `isPublic()` accepts.
     * the posts of all of them are loaded first, through one query
     */
    public function publicIds(array $objects): array
    {
        $postIds = [];

        foreach ($objects as $comment) {
            $postId = (int) $comment->comment_post_ID;

            if ($postId > 0) {
                $postIds[$postId] = $postId;
            }
        }

        if ($postIds !== []) {
            _prime_post_caches(array_values($postIds), false, false);
        }

        return array_map(
            static fn(): true => true,
            array_filter($objects, self::isPublic(...)),
        );
    }

    /**
     * the approved comments of the posts, but those of the private types
     */
    public function dependentIds(PostChange $change): iterable
    {
        if (
            $change->postIds === []
            || !$change->touches('post_status', 'post_type', 'post_password')
        ) {
            return [];
        }

        $postIds = Database::placeholders($change->postIds);
        $privateTypes = Database::placeholders(self::PRIVATE_TYPES);

        return IdQuery::ofComments(
            "comment_post_ID IN ({$postIds})"
                . " AND comment_approved = '1'"
                . " AND comment_type NOT IN ({$privateTypes})",
            [...$change->postIds, ...self::PRIVATE_TYPES],
        );
    }

    protected function publicFields(object $object): array
    {
        return self::FIELDS;
    }

    /**
     * whether the REST API shows the comment
     * to a visitor who is not logged in:
     * an approved comment of a public post, of no private type.
     * the comments of a post with a password are left out,
     * since only a cookie of the visitor tells whether the visitor entered it.
     * a comment of no post is left out as well:
     * the ID 0 names no post, though `get_post()` takes it for the global one
     */
    private static function isPublic(\WP_Comment $comment): bool
    {
        $postId = (int) $comment->comment_post_ID;

        if (
            in_array($comment->comment_type, self::PRIVATE_TYPES, true)
            || $comment->comment_approved !== '1'
            || $postId <= 0
        ) {
            return false;
        }

        $post = get_post($postId);

        return $post instanceof \WP_Post
            && $post->post_password === ''
            && is_post_publicly_viewable($post);
    }
}
