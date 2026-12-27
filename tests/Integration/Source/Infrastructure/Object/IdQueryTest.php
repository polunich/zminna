<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Infrastructure\Object;

use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Source\Infrastructure\Object\IdQuery;

final class IdQueryTest extends WordPressObjectsTestCase
{
    /**
     * one more than a page of the query holds
     */
    private const MANY = 10_001;

    #[Test]
    public function givesTheRowsOfEveryPageInTheOrderOfTheirIds(): void
    {
        $postId = self::factory()->post->create();
        $ids = self::manyComments($postId);
        self::comment(self::factory()->post->create());

        self::assertSame($ids, [...self::commentsOf($postId)]);
    }

    /**
     * a listener of a change may delete what an earlier page gave
     */
    #[Test]
    public function passesOverNoRowWhereOthersGoMeanwhile(): void
    {
        $postId = self::factory()->post->create();
        $ids = self::manyComments($postId);
        $found = [];

        foreach (self::commentsOf($postId) as $id) {
            if ($found === []) {
                self::database()->delete(
                    self::database()->comments,
                    ['comment_ID' => $id],
                );
            }

            $found[] = $id;
        }

        self::assertSame($ids, $found);
    }

    /**
     * as a plugin that sells access to posts does
     */
    #[Test]
    public function givesTheRowsThatAPluginHidesFromTheQueriesOfWordPress(): void
    {
        $postId = self::factory()->post->create();
        $commentId = (int) self::comment($postId)->comment_ID;
        add_action(
            'pre_get_posts',
            static fn(\WP_Query $query) => $query->set('post__in', [0]),
        );
        add_filter(
            'comments_clauses',
            static fn(array $clauses): array => ['where' => '1 = 0'] + $clauses,
        );

        self::assertSame([], get_posts());
        self::assertSame([], get_comments());
        self::assertSame(
            [$postId],
            [...IdQuery::ofPosts('ID = %d', [$postId])],
        );
        self::assertSame([$commentId], [...self::commentsOf($postId)]);
    }

    /**
     * @return \Generator<int>
     */
    private static function commentsOf(int $postId): \Generator
    {
        return IdQuery::ofComments('comment_post_ID = %d', [$postId]);
    }

    /**
     * creates `MANY` comments of the post with one query, and gives their IDs
     *
     * @return list<int>
     */
    private static function manyComments(int $postId): array
    {
        $database = self::database();
        $database->query((string) $database->prepare(
            'INSERT INTO %i (comment_post_ID, comment_author, comment_content)'
                . ' VALUES '
                . implode(', ', array_fill(0, self::MANY, "(%d, '', '')")),
            [$database->comments, ...array_fill(0, self::MANY, $postId)],
        ));
        $firstId = $database->insert_id;

        return range($firstId, $firstId + self::MANY - 1);
    }
}
