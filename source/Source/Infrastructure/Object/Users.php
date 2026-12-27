<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Infrastructure\Object;

use Polunich\Zminna\Source\Domain\Object\ObjectType;
use Polunich\Zminna\Source\Domain\Object\PostChange;

/**
 * the users of the site
 *
 * @internal
 *
 * @extends WordPressObjects<\WP_User>
 */
final readonly class Users extends WordPressObjects
{
    /**
     * the columns that the REST API shows;
     * it keeps the date of registration for editing
     */
    private const FIELDS = [
        'ID',
        'display_name',
        'user_url',
        'user_nicename',
    ];

    public function type(): ObjectType
    {
        return ObjectType::User;
    }

    public function label(): string
    {
        return __('user', 'zminna');
    }

    public function sensitiveNames(): array
    {
        return [
            'user_login',
            'user_pass',
            'user_email',
            'user_activation_key',
        ];
    }

    public function prime(array $ids): void
    {
        cache_users($ids);
    }

    public function object(int $id): ?object
    {
        $user = get_userdata($id);

        return $user instanceof \WP_User ? $user : null;
    }

    /**
     * the users with a published post of a type that the REST API shows,
     * as the REST API counts them to show a user
     */
    public function publicIds(array $objects): array
    {
        $types = array_values(
            get_post_types(['show_in_rest' => true], 'names'),
        );

        if ($objects === [] || $types === []) {
            return [];
        }

        $counts = count_many_users_posts(array_keys($objects), $types, true);

        return array_map(
            static fn(): true => true,
            array_filter(
                $objects,
                static fn(\WP_User $user): bool
                    => (int) ($counts[$user->ID] ?? 0) > 0,
            ),
        );
    }

    /**
     * the authors of the posts that are published
     * before the change or after it
     */
    public function dependentIds(PostChange $change): iterable
    {
        return $change->touches('post_status', 'post_type', 'post_author')
            ? $change->publishedAuthorIds
            : [];
    }

    /**
     * the columns of the row of the user,
     * of which the class declares the ID alone as a property of its own
     */
    public function fields(object $object): array
    {
        $fields = [];

        foreach (get_object_vars($object->data) as $name => $value) {
            if (is_string($name)) {
                $fields[$name] = $value;
            }
        }

        return $fields;
    }

    protected function publicFields(object $object): array
    {
        return self::FIELDS;
    }

    /**
     * the biographical info
     */
    protected function publicMetaKeys(object $object): array
    {
        return ['description'];
    }
}
