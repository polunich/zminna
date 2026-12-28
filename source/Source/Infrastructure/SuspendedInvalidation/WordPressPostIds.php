<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Infrastructure\SuspendedInvalidation;

use Polunich\Zminna\Shared\Infrastructure\Database;
use Polunich\Zminna\Source\Application\SuspendedInvalidation\PostIds;
use Polunich\Zminna\Source\Infrastructure\Object\IdQuery;

/**
 * finds the posts of every status, as the database holds them
 *
 * @internal
 */
final readonly class WordPressPostIds implements PostIds
{
    public function childrenOf(int $postId): array
    {
        $type = Database::current()
            ->resultOf(static fn(): string|false => get_post_type($postId));

        if ($type === false || !is_post_type_hierarchical($type)) {
            return [];
        }

        return iterator_to_array(IdQuery::ofPosts(
            'post_parent = %d AND post_type = %s',
            [$postId, $type],
        ), false);
    }

    public function ofAuthor(int $userId): array
    {
        return iterator_to_array(self::queryOfAuthor($userId), false);
    }

    public function hasAnyOfAuthor(int $userId): bool
    {
        return self::queryOfAuthor($userId)->valid();
    }

    /**
     * @return \Generator<int>
     */
    private static function queryOfAuthor(int $userId): \Generator
    {
        return IdQuery::ofPosts('post_author = %d', [$userId]);
    }
}
