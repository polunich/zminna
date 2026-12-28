<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Infrastructure\Object;

use Polunich\Zminna\Shared\Domain\ObjectType;
use Polunich\Zminna\Shared\Infrastructure\Database;
use Polunich\Zminna\Source\Domain\Object\PostChange;

/**
 * the posts of every post type, attachments among them
 *
 * @internal
 *
 * @extends WordPressObjects<\WP_Post>
 */
final readonly class Posts extends WordPressObjects
{
    /**
     * the fields that the REST API shows for every post type,
     * by the properties of `WP_Post`
     */
    private const FIELDS = [
        'ID',
        'guid',
        'post_date',
        'post_date_gmt',
        'post_modified',
        'post_modified_gmt',
        'post_name',
        'post_status',
        'post_type',
    ];

    /**
     * the fields that the REST API shows for a post type of each feature.
     * the content is not among them, since WordPress shows it through blocks
     * and shortcodes that may depend on the visitor,
     * and its raw form holds the markup of blocks
     *
     * @var array<string, list<string>>
     */
    private const FEATURE_FIELDS = [
        'title' => ['post_title'],
        'author' => ['post_author'],
        'excerpt' => ['post_excerpt'],
        'comments' => ['comment_status', 'ping_status'],
        'page-attributes' => ['menu_order'],
    ];

    /**
     * the features that the REST API gives these post types,
     * whatever features they declare: those of `FEATURE_FIELDS`,
     * `thumbnail`, which shows the featured image,
     * and `custom-fields`, which shows the registered meta
     *
     * @var array<string, list<string>>
     */
    private const FIXED_FEATURES = [
        'post' => [
            'title',
            'author',
            'excerpt',
            'thumbnail',
            'comments',
            'custom-fields',
        ],
        'page' => [
            'title',
            'author',
            'excerpt',
            'thumbnail',
            'comments',
            'page-attributes',
            'custom-fields',
        ],
        'attachment' => [
            'title',
            'author',
            'thumbnail',
            'comments',
            'custom-fields',
        ],
    ];

    public function type(): ObjectType
    {
        return ObjectType::Post;
    }

    public function label(): string
    {
        return __('post', 'zminna');
    }

    public function sensitiveNames(): array
    {
        return ['post_password'];
    }

    public function prime(array $ids): void
    {
        _prime_post_caches($ids, false, true);
    }

    public function object(int $id): ?object
    {
        $post = get_post($id);

        return $post instanceof \WP_Post ? $post : null;
    }

    /**
     * the posts that are publicly viewable.
     * an attachment takes the status of its parent,
     * so the parents are loaded first
     */
    public function publicIds(array $objects): array
    {
        $parentIds = [];

        foreach ($objects as $post) {
            if ($post->post_type === 'attachment' && $post->post_parent > 0) {
                $parentIds[$post->post_parent] = $post->post_parent;
            }
        }

        if ($parentIds !== []) {
            _prime_post_caches(array_values($parentIds), false, false);
        }

        return array_map(
            static fn(): true => true,
            array_filter($objects, is_post_publicly_viewable(...)),
        );
    }

    /**
     * the attachments of the posts, which take their status
     */
    public function dependentIds(PostChange $change): iterable
    {
        return $change->touches('post_status')
            ? self::attachmentIds($change->postIds)
            : [];
    }

    /**
     * the IDs of the attachments of the posts, of every status
     *
     * @param list<int> $postIds
     *
     * @return iterable<int>
     */
    public static function attachmentIds(array $postIds): iterable
    {
        if ($postIds === []) {
            return [];
        }

        $parentIds = Database::placeholders($postIds);

        return IdQuery::ofPosts(
            "post_type = 'attachment' AND post_parent IN ({$parentIds})",
            $postIds,
        );
    }

    /**
     * those of every type, those of the features of the type,
     * the parent of a hierarchical type,
     * and the caption, the parent and the media type of an attachment.
     * the excerpt of a post with a password is left out:
     * the REST API shows it only with the password,
     * and only a cookie of the visitor tells whether the visitor entered it
     */
    protected function publicFields(object $object): array
    {
        $fields = self::FIELDS;

        foreach (self::FEATURE_FIELDS as $feature => $featureFields) {
            if (self::hasFeature($object, $feature)) {
                $fields = [...$fields, ...$featureFields];
            }
        }

        if ($object->post_type === 'attachment') {
            $fields = [
                ...$fields,
                'post_excerpt',
                'post_parent',
                'post_mime_type',
            ];
        } elseif (is_post_type_hierarchical($object->post_type)) {
            $fields[] = 'post_parent';
        }

        if ($object->post_password !== '') {
            $fields = array_values(array_diff($fields, ['post_excerpt']));
        }

        return $fields;
    }

    /**
     * the template of a post of every type,
     * the featured image of a type with the feature,
     * and the alternative text of an attachment
     */
    protected function publicMetaKeys(object $object): array
    {
        $keys = ['_wp_page_template'];

        if (self::hasFeature($object, 'thumbnail')) {
            $keys[] = '_thumbnail_id';
        }

        if ($object->post_type === 'attachment') {
            $keys[] = '_wp_attachment_image_alt';
        }

        return $keys;
    }

    /**
     * the REST API shows the registered meta of a post type with custom fields
     */
    protected function hasRegisteredMeta(object $object): bool
    {
        return self::hasFeature($object, 'custom-fields');
    }

    protected function subtype(object $object): string
    {
        return $object->post_type;
    }

    /**
     * whether the schema of the REST API for the type of the post
     * holds the feature
     */
    private static function hasFeature(\WP_Post $post, string $feature): bool
    {
        $features = self::FIXED_FEATURES[$post->post_type] ?? null;

        return $features === null
            ? post_type_supports($post->post_type, $feature)
            : in_array($feature, $features, true);
    }
}
