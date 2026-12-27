<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Infrastructure\Object;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Source\Domain\Object\PostChange;
use Polunich\Zminna\Source\Infrastructure\Object\Comments;

final class CommentsTest extends WordPressObjectsTestCase
{
    #[Test]
    public function seesAnApprovedCommentOfAPublicPostWithoutAPassword(): void
    {
        $publishedId = self::factory()->post->create();
        $privateId = self::factory()->post->create([
            'post_status' => 'private',
        ]);
        $protectedId = self::factory()->post->create([
            'post_password' => 'secret',
        ]);
        $approved = self::comment($publishedId);
        $comments = [
            $approved,
            self::comment($publishedId, ['comment_approved' => '0']),
            self::comment($publishedId, ['comment_approved' => 'spam']),
            self::comment($publishedId, ['comment_type' => 'note']),
            self::comment($publishedId, ['comment_type' => 'reaction']),
            self::comment($privateId),
            self::comment($protectedId),
        ];

        self::assertSame(
            [(int) $approved->comment_ID],
            self::publicIds(new Comments(), $comments),
        );
    }

    #[Test]
    public function seesNoCommentOfNoPostWhileAPublicPostIsTheGlobalOne(): void
    {
        $GLOBALS['post'] = get_post(self::factory()->post->create());
        $commentOfNoPost = self::comment(0);

        self::assertSame(
            [],
            self::publicIds(new Comments(), [$commentOfNoPost]),
        );
    }

    #[Test]
    public function readsTheCommentsOfPostsWithAQueryForTheirPosts(): void
    {
        $comments = [
            self::comment(self::factory()->post->create()),
            self::comment(self::factory()->post->create()),
        ];
        array_map(
            static fn(\WP_Comment $comment) => clean_post_cache(
                (int) $comment->comment_post_ID,
            ),
            $comments,
        );
        $queryCount = self::database()->num_queries;

        $ids = self::publicIds(new Comments(), $comments);

        self::assertSame(1, self::database()->num_queries - $queryCount);
        self::assertCount(2, $ids);
    }

    #[Test]
    public function showsTheFieldsThatTheRestApiShowsForAComment(): void
    {
        $comment = self::comment(self::factory()->post->create());

        self::assertSame(
            [
                'comment_ID',
                'comment_approved',
                'comment_author',
                'comment_author_url',
                'comment_content',
                'comment_date',
                'comment_date_gmt',
                'comment_parent',
                'comment_post_ID',
                'comment_type',
                'user_id',
            ],
            self::shownFields(new Comments(), $comment),
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function fieldsThatHideOrShowComments(): iterable
    {
        yield 'the status' => ['post_status'];
        yield 'the type' => ['post_type'];
        yield 'the password' => ['post_password'];
    }

    #[Test]
    #[DataProvider('fieldsThatHideOrShowComments')]
    public function dependsOnThePostWithEachApprovedComment(
        string $field,
    ): void {
        $postId = self::factory()->post->create();
        $approved = self::comment($postId);
        self::comment($postId, ['comment_approved' => '0']);
        self::comment($postId, ['comment_type' => 'note']);
        self::comment(self::factory()->post->create());

        self::assertSame(
            [(int) $approved->comment_ID],
            [...(new Comments())->dependentIds(self::change($postId, $field))],
        );
    }

    #[Test]
    public function dependsOnNoOtherFieldOfAPost(): void
    {
        $postId = self::factory()->post->create();
        self::comment($postId);

        self::assertSame([], (new Comments())->dependentIds(
            self::change($postId, 'post_title', 'post_author'),
        ));
    }

    #[Test]
    public function dependsOnNoPostForAChangeOfNone(): void
    {
        self::comment(self::factory()->post->create());

        self::assertSame(
            [],
            (new Comments())->dependentIds(PostChange::ofInheritedStatus([])),
        );
    }
}
